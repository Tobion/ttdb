<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Competition\CompetitionType;
use App\Entity\Category;
use App\Entity\Competition;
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
 * Filter of the league groups by competition ("ist" / "ist nicht"); a group belongs to it through its
 * category. Only leagues are offered (only they have groups), newest season first.
 */
final class GroupCompetitionFilter implements FilterInterface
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
                'class' => Competition::class,
                'query_builder' => static fn(EntityRepository $competitions): QueryBuilder => $competitions
                    ->createQueryBuilder('c')
                    ->join('c.season', 's')
                    ->addSelect('s')
                    ->andWhere('c.type = :league')
                    ->setParameter('league', CompetitionType::League)
                    ->orderBy('s.startsOn', SortDirection::Descending),
                'choice_label' => CompetitionChoiceType::label(...),
            ]);
    }

    public function apply(
        QueryBuilder $queryBuilder,
        FilterDataDto $filterDataDto,
        ?FieldDto $fieldDto,
        EntityDto $entityDto,
    ): void {
        if (!$filterDataDto->getValue() instanceof Competition) {
            return;
        }

        $parameter = $filterDataDto->getParameterName();
        $inCompetition = sprintf(
            '%s.category IN (SELECT %2$s_c FROM %3$s %2$s_c WHERE %2$s_c.competition = :%2$s)',
            $filterDataDto->getEntityAlias(),
            $parameter,
            Category::class,
        );

        $queryBuilder->andWhere(
            '!=' === $filterDataDto->getComparison() ? sprintf('NOT (%s)', $inCompetition) : $inCompetition,
        )->setParameter($parameter, $filterDataDto->getValue());
    }
}
