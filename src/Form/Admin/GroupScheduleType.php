<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Team;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The TK's schedule of a league group (SPEC §4): a seed per team (field name: team id) and the
 * steps as buttons.
 */
final class GroupScheduleType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<Team> $teams */
        $teams = $options['teams'];

        foreach ($teams as $team) {
            $builder->add($team->id->toRfc4122(), IntegerType::class, [
                'label' => $team->name,
                'required' => false,
                'constraints' => [new Assert\Range(min: 1, max: 999)],
                'translation_domain' => false,
            ]);
        }

        $builder->add('seedByPoints', SubmitType::class, [
            'label' => 'schedule.seed_by_points',
            'attr' => ['class' => 'btn btn-secondary'],
            'validate' => false,
        ])->add('saveSeeds', SubmitType::class, [
            'label' => 'schedule.save_seeds',
            'attr' => ['class' => 'btn btn-secondary'],
        ])->add('generate', SubmitType::class, [
            'label' => 'schedule.generate',
            'attr' => ['class' => 'btn btn-primary'],
        ])->add('publish', SubmitType::class, [
            'label' => 'schedule.publish',
            'attr' => ['class' => 'btn btn-success'],
            'validate' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('teams');
        $resolver->setAllowedTypes('teams', 'array');
        $resolver->setDefaults(['translation_domain' => 'admin']);
    }
}
