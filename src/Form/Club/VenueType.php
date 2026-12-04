<?php

declare(strict_types=1);

namespace App\Form\Club;

use App\Domain\Venue\Weekday;
use App\Form\AddressType;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class VenueType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $time = ['widget' => 'single_text', 'input' => 'datetime_immutable'];

        $builder
            ->add('name', TextType::class, ['label' => 'club_admin.venue.name'])
            ->add('address', AddressType::class)
            ->add('phone', TelType::class, ['label' => 'club_admin.venue.phone', 'required' => false])
            ->add('weekday', EnumType::class, [
                'label' => 'club_admin.venue.weekday',
                'class' => Weekday::class,
                'choice_label' => static fn(Weekday $weekday): string => 'weekday.' . $weekday->value,
            ])
            ->add('defaultStartTime', TimeType::class, ['label' => 'club_admin.venue.start_time', ...$time])
            ->add('opensAt', TimeType::class, ['label' => 'club_admin.venue.opens_at', 'required' => false, ...$time])
            ->add('closesAt', TimeType::class, ['label' => 'club_admin.venue.closes_at', 'required' => false, ...$time])
            ->add('maxParallelMatches', IntegerType::class, [
                'label' => 'club_admin.venue.max_parallel_matches',
                'help' => 'club_admin.venue.max_parallel_matches_help',
                'attr' => ['min' => 1],
            ])
            ->add('active', CheckboxType::class, [
                'label' => 'club_admin.venue.active',
                'help' => 'club_admin.venue.active_help',
                'required' => false,
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => VenueData::class]);
    }
}
