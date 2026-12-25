<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Competition\CompetitionType as Type;
use App\Entity\Category;
use App\Entity\MatchGroup;
use App\Entity\Person;
use App\Entity\Team;
use App\Entity\Venue;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TeamAssignmentType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $team = $options['team'] instanceof Team
            ? $options['team']
            : throw new \LogicException('The "team" option is required.');
        $competition = $team->competition;

        $builder->add('category', EntityType::class, [
            'label' => 'team.category',
            'class' => Category::class,
            'choice_label' => 'name',
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('c')
                ->andWhere('c.competition = :competition')
                ->setParameter('competition', $competition)
                ->orderBy('c.sort'),
            'required' => false,
            'placeholder' => 'team.not_assigned',
        ]);

        if (Type::Cup === $competition->type) {
            $builder->add('seed', IntegerType::class, ['label' => 'team.seed', 'required' => false]);
        }

        if (Type::League === $competition->type) {
            $builder->add('group', EntityType::class, [
                'label' => 'team.group',
                'class' => MatchGroup::class,
                'choice_label' => 'name',
                'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('g')
                    ->join('g.category', 'c')
                    ->andWhere('c.competition = :competition')
                    ->setParameter('competition', $competition)
                    ->orderBy('c.sort')
                    ->addOrderBy('g.name'),
                'required' => false,
                'placeholder' => 'team.not_assigned',
            ]);
            // Like the club admin's team form, but optional and with any person as captain (SPEC §3).
            $builder->add('venue', EntityType::class, [
                'label' => 'team.venue',
                'class' => Venue::class,
                // The club's active venues, and the current one even if it is no longer active.
                'choices' => array_values(
                    $team
                        ->club
                        ->venues
                        ->filter(static fn(Venue $venue): bool => $venue->active || $venue === $team->venue)
                        ->toArray(),
                ),
                'choice_label' => 'name',
                'required' => false,
                'placeholder' => 'team.no_venue',
            ])->add('captain', EntityType::class, [
                'label' => 'team.captain',
                'class' => Person::class,
                'choice_label' => static fn(Person $person): string => $person->sortName,
                'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('p')
                    ->orderBy('p.lastName')
                    ->addOrderBy('p.firstName'),
                'required' => false,
                'placeholder' => 'team.no_captain',
            ]);
        }

        $builder->add('withdrawnAt', DateType::class, [
            'label' => 'team.withdrawn_at',
            'help' => 'team.withdrawn_at_help',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'required' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TeamAssignmentData::class,
            'translation_domain' => 'admin',
            'edit' => true,
        ]);
        $resolver->setRequired('team');
        $resolver->setAllowedTypes('team', Team::class);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
