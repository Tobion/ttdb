<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Region;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SeasonType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $date = ['widget' => 'single_text', 'input' => 'datetime_immutable'];

        $builder
            ->add('region', EntityType::class, [
                'label' => 'season.region',
                'class' => Region::class,
                'choice_label' => 'name',
                'disabled' => $options['edit'],
            ])
            ->add('startYear', IntegerType::class, [
                'label' => 'season.start_year',
                'help' => 'season.start_year_help',
                'disabled' => $options['edit'],
            ])
            ->add('startsOn', DateType::class, ['label' => 'season.starts_on', ...$date])
            ->add('endsOn', DateType::class, ['label' => 'season.ends_on', ...$date])
            ->add('registrationDeadline', DateType::class, [
                'label' => 'season.registration_deadline',
                'help' => 'season.registration_deadline_help',
                'required' => false,
                ...$date,
            ])
            ->add('lateRegistrationDeadline', DateType::class, [
                'label' => 'season.late_registration_deadline',
                'help' => 'season.late_registration_deadline_help',
                'required' => false,
                ...$date,
            ])
            ->add('substituteLimit', IntegerType::class, [
                'label' => 'season.substitute_limit',
                'help' => 'season.substitute_limit_help',
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SeasonData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
