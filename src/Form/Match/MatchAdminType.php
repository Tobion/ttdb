<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\Venue;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * TK only: date/time, venue, status (incl. forfeit) and public note of a match.
 */
final class MatchAdminType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('scheduledAt', DateTimeType::class, [
            'label' => 'match.scheduled_at',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'required' => false,
        ])->add('venue', EntityType::class, [
            'label' => 'match.venue',
            'class' => Venue::class,
            'choices' => $options['venues'],
            'choice_label' => static fn(Venue $venue): string => $venue->name . ' (' . $venue->club->shortName . ')',
            'required' => false,
            'placeholder' => 'match.no_venue',
        ])->add('status', ChoiceType::class, [
            'label' => 'match.status',
            'help' => 'match.status_help',
            'choices' => [
                'match.status_result' => MatchAdminData::STATUS_RESULT,
                'match.status_scheduled' => MatchAdminData::STATUS_SCHEDULED,
                'match.status_postponed' => MatchAdminData::STATUS_POSTPONED,
                'match.status_cancelled' => MatchAdminData::STATUS_CANCELLED,
                'match.status_forfeit_home' => MatchAdminData::STATUS_FORFEIT_HOME,
                'match.status_forfeit_away' => MatchAdminData::STATUS_FORFEIT_AWAY,
                'match.status_forfeit_both' => MatchAdminData::STATUS_FORFEIT_BOTH,
            ],
        ])->add('publicNote', TextType::class, [
            'label' => 'match.public_note',
            'help' => 'match.public_note_help',
            'required' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MatchAdminData::class]);
        $resolver->setRequired('venues');
        $resolver->setAllowedTypes('venues', 'array');
    }
}
