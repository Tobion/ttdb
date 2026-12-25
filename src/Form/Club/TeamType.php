<?php

declare(strict_types=1);

namespace App\Form\Club;

use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Venue;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

final class TeamType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<Player> $players */
        $players = $options['players'];
        /** @var list<Venue> $venues */
        $venues = $options['venues'];
        $playerCount = is_int($options['player_count']) ? $options['player_count'] : 0;

        $builder->add('number', IntegerType::class, [
            'label' => 'club_admin.team.number',
            'help' => 'club_admin.team.number_help',
            'attr' => ['min' => 1, 'max' => 99],
        ]);

        for ($slot = 1; $slot <= $playerCount; ++$slot) {
            $builder->add('player' . $slot, EntityType::class, [
                'label' => 'club_admin.team.player',
                'label_translation_parameters' => ['%number%' => $slot],
                'class' => Player::class,
                'choices' => $players,
                'choice_label' => static fn(Player $player): string => $player->person->sortName,
                'placeholder' => 'club_admin.team.choose_player',
                'constraints' => [new NotNull(message: 'team.player_required')],
            ]);
        }

        // League teams have a venue and a captain; cup teams only their two players.
        if (!$options['league']) {
            return;
        }

        $builder->add('venue', EntityType::class, [
            'label' => 'club_admin.team.venue',
            'class' => Venue::class,
            'choices' => $venues,
            'choice_label' => 'name',
            'placeholder' => 'club_admin.team.choose_venue',
            'constraints' => [new NotNull(message: 'team.venue_required')],
        ])->add('captain', EntityType::class, [
            'label' => 'club_admin.team.captain',
            'help' => 'club_admin.team.captain_help',
            'class' => Person::class,
            'choice_label' => static fn(Person $person): string => $person->sortName,
            'choices' => self::captains($players, $builder->getData()),
            'placeholder' => 'club_admin.team.choose_captain',
            'constraints' => [new NotNull(message: 'team.captain_required')],
        ]);
    }

    /**
     * The club's players of the season, and the current captain even if they aren't one of them (set by the TK).
     *
     * @param list<Player> $players
     *
     * @return list<Person>
     */
    private static function captains(array $players, mixed $data): array
    {
        $persons = array_map(static fn(Player $player): Person => $player->person, $players);
        $current = $data instanceof TeamData ? $data->captain : null;

        if (null !== $current && !in_array($current, $persons, strict: true)) {
            $persons[] = $current;
        }

        return $persons;
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => TeamData::class, 'league' => true]);
        $resolver->setRequired(['players', 'venues', 'player_count']);
        $resolver->setAllowedTypes('players', 'array');
        $resolver->setAllowedTypes('venues', 'array');
        $resolver->setAllowedTypes('player_count', 'int');
        $resolver->setAllowedTypes('league', 'bool');
    }
}
