<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Tournament\EntryStatus;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\Venue;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * TK only (SPEC §2.3): name, evening, venue and group leader of a tournament group, and the players' statuses.
 */
final class GroupAdminType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $group = $options['group'] instanceof TournamentGroup
            ? $options['group']
            : throw new \LogicException('The "group" option is required.');
        $entries = array_values(array_map(
            static fn($membership): TournamentEntry => $membership->entry,
            $group->entries->toArray(),
        ));

        $builder->add('name', TextType::class, [
            'label' => 'tournament.group_name',
            'empty_data' => '',
        ])->add('scheduledAt', DateTimeType::class, [
            'label' => 'match.scheduled_at',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
        ])->add('venue', EntityType::class, [
            'label' => 'match.venue',
            'class' => Venue::class,
            'choices' => $options['venues'],
            'choice_label' => static fn(Venue $venue): string => $venue->name . ' (' . $venue->club->shortName . ')',
            'required' => false,
            'placeholder' => 'match.no_venue',
        ])->add('leader', EntityType::class, [
            'label' => 'tournament.leader',
            'class' => TournamentEntry::class,
            'choices' => $entries,
            'choice_label' => static fn(TournamentEntry $entry): string => $entry->player->person->sortName,
            'required' => false,
            'placeholder' => 'tournament.no_leader',
        ]);

        $statuses = $builder->create('statuses', FormType::class, ['label' => false, 'data_class' => null]);

        foreach ($entries as $entry) {
            $statuses->add($entry->id->toRfc4122(), EnumType::class, [
                'class' => EntryStatus::class,
                'label' => $entry->player->person->sortName,
                'translation_domain' => false,
                'choice_label' => static fn(EntryStatus $status): string => 'tournament.status.' . $status->value,
                'choice_translation_domain' => 'messages',
                'property_path' => '[' . $entry->id->toRfc4122() . ']',
            ]);
        }

        $builder->add($statuses);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => GroupAdminData::class]);
        $resolver->setRequired(['group', 'venues']);
        $resolver->setAllowedTypes('group', TournamentGroup::class);
        $resolver->setAllowedTypes('venues', 'array');
    }
}
