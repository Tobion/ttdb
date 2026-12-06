<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\GameDefinition;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Match report form built from the match format (SPEC §2.2.1). Options: "format" and per side the
 * selectable players as label => player id ("home_players", "away_players").
 */
final class MatchReportType extends AbstractType
{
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

        $time = ['widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false];
        $builder->add($games)->add('playedAt', DateTimeType::class, [
            'label' => 'match.played_at',
            'help' => 'match.played_at_help',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
        ])->add('startedAt', TimeType::class, [
            'label' => 'match.started_at',
            ...$time,
        ])->add('endedAt', TimeType::class, [
            'label' => 'match.ended_at',
            ...$time,
        ])->add('remarks', TextareaType::class, [
            'label' => 'match.remarks',
            'help' => 'match.remarks_help',
            'required' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MatchReportData::class]);
        $resolver->setRequired(['format', 'home_players', 'away_players']);
        $resolver->setAllowedTypes('format', MatchFormat::class);
        $resolver->setAllowedTypes('home_players', 'array');
        $resolver->setAllowedTypes('away_players', 'array');
    }

    /**
     * @param array<array-key, mixed> $choices label => player id
     *
     * @return array<string, mixed>
     */
    private static function playerField(array $choices, string $label, string $key): array
    {
        return [
            'label' => $label,
            'translation_domain' => false,
            'choices' => $choices,
            'choice_translation_domain' => false,
            'placeholder' => '–',
            'constraints' => [new NotBlank(message: 'match.player_required')],
            'property_path' => '[' . $key . ']',
        ];
    }
}
