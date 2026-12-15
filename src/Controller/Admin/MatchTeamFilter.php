<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Team;
use App\Form\Admin\CompetitionChoiceType;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use EasyCorp\Bundle\EasyAdminBundle\Form\Filter\Type\EntityFilterType;
use SortDirection;

/**
 * Filter of the match list by a team playing at home or away ("ist" / "ist nicht").
 */
final class MatchTeamFilter implements FilterInterface
{
    use FilterTrait;

    public static function new(string $propertyName, string $label): self
    {
        return new self()
            ->setFilterFqcn(self::class)
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setFormType(EntityFilterType::class)
            ->setFormTypeOption('mapped', false)
            ->setFormTypeOption('value_type_options', [
                'class' => Team::class,
                // Newest season first, league before cup; club and competition loaded for the labels
                'query_builder' => static fn(EntityRepository $teams): QueryBuilder => $teams
                    ->createQueryBuilder('t')
                    ->join('t.club', 'club')
                    ->join('t.competition', 'competition')
                    ->join('competition.season', 'season')
                    ->join('season.region', 'region')
                    ->addSelect('club', 'competition', 'season', 'region')
                    ->orderBy('season.startsOn', SortDirection::Descending)
                    ->addOrderBy('competition.type', SortDirection::Descending)
                    ->addOrderBy('club.shortName', SortDirection::Ascending)
                    ->addOrderBy('t.number', SortDirection::Ascending),
                'choice_label' => static fn(Team $team): string => (
                    $team->name . ' · ' . CompetitionChoiceType::label($team->competition)
                ),
            ]);
    }

    public function apply(
        QueryBuilder $queryBuilder,
        FilterDataDto $filterDataDto,
        ?FieldDto $fieldDto,
        EntityDto $entityDto,
    ): void {
        if (!$filterDataDto->getValue() instanceof Team) {
            return;
        }

        $alias = $filterDataDto->getEntityAlias();
        $parameter = $filterDataDto->getParameterName();
        // Never NULL (cup matches of later rounds may have no teams yet), so "ist nicht" keeps them.
        $plays = sprintf(
            '((%1$s.homeTeam IS NOT NULL AND %1$s.homeTeam = :%2$s) OR (%1$s.awayTeam IS NOT NULL AND %1$s.awayTeam = :%2$s))',
            $alias,
            $parameter,
        );

        $queryBuilder->andWhere(
            '!=' === $filterDataDto->getComparison() ? sprintf('NOT %s', $plays) : $plays,
        )->setParameter($parameter, $filterDataDto->getValue());
    }
}
