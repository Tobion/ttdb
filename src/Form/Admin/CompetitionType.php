<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Competition\CompetitionType as Type;
use App\Domain\Tournament\TournamentRule;
use App\Entity\Season;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use SortDirection;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CompetitionType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $date = ['widget' => 'single_text', 'input' => 'datetime_immutable', 'required' => false];

        $builder
            ->add('season', EntityType::class, [
                'label' => 'competition.season',
                'class' => Season::class,
                'choice_label' => 'label',
                'query_builder' =>
                    static fn(EntityRepository $repository): QueryBuilder => $repository->createQueryBuilder(
                        's',
                    )->orderBy('s.startsOn', SortDirection::Descending),
                'disabled' => $options['edit'],
            ])
            ->add('type', EnumType::class, [
                'label' => 'competition.type',
                'class' => Type::class,
                'choice_label' => static fn(Type $type): string => 'competition.type_' . $type->value,
                'disabled' => $options['edit'],
            ])
            ->add('name', TextType::class, ['label' => 'competition.name'])
            ->add('shortName', TextType::class, [
                'label' => 'competition.short_name',
                'help' => 'competition.short_name_help',
                'attr' => ['maxlength' => 30],
            ])
            ->add('firstHalfFrom', DateType::class, ['label' => 'competition.first_half_from', ...$date])
            ->add('firstHalfTo', DateType::class, ['label' => 'competition.first_half_to', ...$date])
            ->add('secondHalfFrom', DateType::class, ['label' => 'competition.second_half_from', ...$date])
            ->add('secondHalfTo', DateType::class, ['label' => 'competition.second_half_to', ...$date])
            ->add('teamPrefix', TextType::class, [
                'label' => 'competition.team_prefix',
                'help' => 'competition.team_prefix_help',
                'required' => false,
                'attr' => ['maxlength' => 5],
            ])
            ->add('tournamentRule', EnumType::class, [
                'label' => 'competition.tournament_rule',
                'help' => 'competition.tournament_rule_help',
                'class' => TournamentRule::class,
                'choice_label' => static fn(TournamentRule $rule): string => (
                    'competition.tournament_rule_' . $rule->value
                ),
                'required' => false,
                'placeholder' => false,
            ])
            ->add('registrationDeadline', DateType::class, [
                'label' => 'competition.registration_deadline',
                'help' => 'competition.registration_deadline_help',
                ...$date,
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'competition.notes',
                'help' => 'competition.notes_help',
                'required' => false,
                'attr' => ['rows' => 4],
            ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CompetitionData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
