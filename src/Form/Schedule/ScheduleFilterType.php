<?php

declare(strict_types=1);

namespace App\Form\Schedule;

use App\Entity\Category;
use App\Entity\Club;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TournamentEntry;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use SortDirection;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * GET filter form of the season schedule; choices are limited to the season ("season" option).
 */
final class ScheduleFilterType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $season = $options['season'] instanceof Season
            ? $options['season']
            : throw new \LogicException('The "season" option is required.');

        $builder->add('club', EntityType::class, [
            'label' => 'schedule.club',
            'class' => Club::class,
            'choice_label' => 'shortName',
            'choice_value' => 'slug',
            'placeholder' => 'schedule.all',
            'required' => false,
            // Clubs with a team or a tournament player in the season.
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('club')
                ->andWhere(
                    'EXISTS (SELECT 1 FROM '
                    . Team::class
                    . ' t JOIN t.competition c WHERE t.club = club AND c.season = :season)'
                    . ' OR EXISTS (SELECT 1 FROM '
                    . PlayerRegistration::class
                    . ' reg JOIN '
                    . TournamentEntry::class
                    . ' e WITH e.player = reg.player JOIN e.competition ec'
                    . ' WHERE reg.club = club AND reg.season = :season AND ec.season = :season)',
                )
                ->setParameter('season', $season)
                ->orderBy('club.shortName'),
        ])->add('team', EntityType::class, [
            'label' => 'schedule.team',
            'class' => Team::class,
            'choice_label' => static fn(Team $team): string => $team->name . ' (' . $team->competition->shortName . ')',
            'placeholder' => 'schedule.all',
            'required' => false,
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('t')
                ->join('t.competition', 'c')
                ->join('t.club', 'club')
                ->addSelect('c', 'club')
                ->andWhere('c.season = :season')
                ->setParameter('season', $season)
                ->orderBy('c.type', SortDirection::Descending)
                ->addOrderBy('club.shortName')
                ->addOrderBy('t.number'),
        ])->add('category', EntityType::class, [
            'label' => 'schedule.category',
            'class' => Category::class,
            'choice_label' => static fn(Category $category): string => (
                $category->competition->shortName . ' – ' . $category->name
            ),
            'placeholder' => 'schedule.all',
            'required' => false,
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('cat')
                ->join('cat.competition', 'c')
                ->addSelect('c')
                ->andWhere('c.season = :season')
                ->setParameter('season', $season)
                ->orderBy('c.type', SortDirection::Descending)
                ->addOrderBy('cat.sort')
                ->addOrderBy('cat.name'),
        ])->add('from', DateType::class, [
            'label' => 'schedule.from',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'required' => false,
        ])->add('to', DateType::class, [
            'label' => 'schedule.to',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'required' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ScheduleFilter::class,
            'method' => 'GET',
            'csrf_protection' => false,
            'allow_extra_fields' => true,
        ]);
        $resolver->setRequired('season');
        $resolver->setAllowedTypes('season', Season::class);
    }
}
