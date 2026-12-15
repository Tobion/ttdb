<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use SortDirection;

/**
 * Entity filter for a season association: labelled by name ("2027/28"), newest season first.
 * (Entities have no __toString(), so every entity filter needs a choice label.)
 */
final class SeasonFilter
{
    public static function new(string $propertyName, string $label): EntityFilter
    {
        return EntityFilter::new($propertyName, $label)->setFormTypeOption(
            'value_type_options.choice_label',
            'label',
        )->setFormTypeOption('value_type_options.query_builder', static fn(
            EntityRepository $repository,
        ): QueryBuilder => $repository->createQueryBuilder('s')->orderBy('s.startsOn', SortDirection::Descending));
    }
}
