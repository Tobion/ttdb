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
 * The TK's cup draw of a category (SPEC §2.4): a seed per team (field name: team id) and the draw
 * steps as buttons.
 */
final class CupDrawType extends AbstractType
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
            'label' => 'cup.seed_by_points',
            'attr' => ['class' => 'btn btn-secondary'],
            'validate' => false,
        ])->add('saveSeeds', SubmitType::class, [
            'label' => 'cup.save_seeds',
            'attr' => ['class' => 'btn btn-secondary'],
        ])->add('build', SubmitType::class, [
            'label' => 'cup.build',
            'attr' => ['class' => 'btn btn-primary'],
        ])->add('publish', SubmitType::class, [
            'label' => 'cup.publish',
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
