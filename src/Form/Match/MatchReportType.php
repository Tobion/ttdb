<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\Forfeit;
use App\Domain\Match\GameDefinition;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Match report form built from the match format (SPEC §2.2.1). Options: "format" and per side the
 * selectable players as label => player id ("home_players", "away_players").
 */
final class MatchReportType extends AbstractType
{
    private const string PLAYED_GROUP = 'played';

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $format = $options['format'] instanceof MatchFormat
            ? $options['format']
            : throw new \LogicException('The "format" option is required.');
        $choices = [
            Side::Home->value => is_array($options['home_players']) ? $options['home_players'] : [],
            Side::Away->value => is_array($options['away_players']) ? $options['away_players'] : [],
        ];

        $builder->add('noShow', EnumType::class, [
            'class' => Forfeit::class,
            'choices' => [Forfeit::Away, Forfeit::Home],
            'choice_label' => static fn(Forfeit $team): string => 'match.no_show_' . $team->value,
            'label' => 'match.no_show',
            'help' => 'match.no_show_help',
            'placeholder' => 'match.no_show_none',
            'required' => false,
            'attr' => ['data-action' => 'change->match-outcome#toggle'],
        ]);

        $lineup = $builder->create('lineup', FormType::class, [
            'label' => false,
            'data_class' => null,
            'error_bubbling' => false,
        ]);

        foreach ([Side::Home, Side::Away] as $side) {
            foreach ($format->positions($side) as $position) {
                $lineup->add(
                    $position,
                    ChoiceType::class,
                    self::playerField($choices[$side->value], $position, $position),
                );
            }
        }

        $builder->add($lineup);

        if (array_any($format->games(), static fn(GameDefinition $game): bool => $game->hasFreePlayerChoice())) {
            $doubles = $builder->create('doubles', FormType::class, [
                'label' => false,
                'data_class' => null,
                'error_bubbling' => false,
            ]);

            foreach ([Side::Home, Side::Away] as $side) {
                foreach ([1, 2] as $slot) {
                    $key = $side->value . $slot;
                    $doubles->add($key, ChoiceType::class, self::playerField($choices[$side->value], 'Doppel', $key));
                }
            }

            $builder->add($doubles);
        }

        $games = $builder->create('games', FormType::class, [
            'label' => false,
            'data_class' => null,
            'error_bubbling' => false,
        ]);

        foreach ($format->games() as $definition) {
            $games->add((string) $definition->number, GameInputType::class, [
                'label' => $definition->label,
                'property_path' => '[' . $definition->number . ']',
            ]);
        }

        $builder->add($games)->add('playedAt', DateTimeType::class, [
            'label' => 'match.played_at',
            'help' => 'match.played_at_help',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
        ])->add('remarks', TextareaType::class, [
            'label' => 'match.remarks',
            'required' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MatchReportData::class,
            // The players are only required when the match was played (not for a no-show).
            'validation_groups' => static fn(FormInterface $form): array => (
                null === $form->get('noShow')->getData() ? ['Default', self::PLAYED_GROUP] : ['Default']
            ),
        ]);
        $resolver->setRequired(['format', 'home_players', 'away_players']);
        $resolver->setAllowedTypes('format', MatchFormat::class);
        $resolver->setAllowedTypes('home_players', 'array');
        $resolver->setAllowedTypes('away_players', 'array');
    }

    /**
     * A player select: grouped choices, enhanced to an autocomplete (Symfony UX / Tom Select) that also
     * finds players by licence number and shows it on the right (assets/player_select.js). Without
     * JavaScript it is a plain select with the same groups.
     *
     * @param array<array-key, mixed> $choices {@see MatchPlayerChoices::choices()}
     *
     * @return array<string, mixed>
     */
    private static function playerField(array $choices, string $label, string $key): array
    {
        /** @var array<string, string> $labels */
        $labels = is_array($choices['labels'] ?? null) ? $choices['labels'] : [];
        /** @var array<string, ?int> $licences */
        $licences = is_array($choices['licences'] ?? null) ? $choices['licences'] : [];

        /** @var array<string, string> $firstNames */
        $firstNames = is_array($choices['firstNames'] ?? null) ? $choices['firstNames'] : [];

        return [
            'label' => $label,
            'translation_domain' => false,
            'choices' => $choices['choices'] ?? [],
            'choice_label' => static fn(string $value): string => $labels[$value] ?? $value,
            // Tom Select copies an option's data-* attributes into its data ("licence"); the first name: game_players_controller.js.
            'choice_attr' => static fn(string $value): array => array_filter(
                [
                    'data-licence' => $licences[$value] ?? null,
                    'data-first-name' => $firstNames[$value] ?? null,
                ],
                static fn(int|string|null $attribute): bool => null !== $attribute,
            ),
            'choice_translation_domain' => false,
            'placeholder' => '–',
            // Shown once per team (templates/match/edit.html.twig)
            'constraints' => [new NotBlank(message: 'match.players_required', groups: [self::PLAYED_GROUP])],
            'property_path' => '[' . $key . ']',
            'autocomplete' => true,
            'tom_select_options' => [
                'searchField' => ['text', 'licence'],
                'lockOptgroupOrder' => true,
            ],
        ];
    }
}
