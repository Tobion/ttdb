<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use EasyCorp\Bundle\EasyAdminBundle\Form\Filter\Type\TextFilterType;
use Symfony\Component\Uid\Uuid;

/**
 * Audit log filter on the history of one record (its id): the entries of the record and of its parts, e.g.
 * a match's games and sets (see {@see \App\Query\AuditHistoryQuery}). Set by the "history" actions.
 */
final class AuditSubjectFilter implements FilterInterface
{
    use FilterTrait;

    /** @var \Closure(Uuid): list<string> */
    private \Closure $relatedIds;

    /**
     * @param \Closure(Uuid): list<string> $relatedIds ids of the record and its parts
     */
    public static function new(string $propertyName, string $label, \Closure $relatedIds): self
    {
        $filter = new self()
            ->setFilterFqcn(self::class)
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setFormType(TextFilterType::class)
            ->setFormTypeOption('translation_domain', 'EasyAdminBundle');
        $filter->relatedIds = $relatedIds;

        return $filter;
    }

    public function apply(
        QueryBuilder $queryBuilder,
        FilterDataDto $filterDataDto,
        ?FieldDto $fieldDto,
        EntityDto $entityDto,
    ): void {
        $id = self::id($filterDataDto->getValue());
        if (null === $id) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        $parameter = $filterDataDto->getParameterName();
        $queryBuilder->andWhere(sprintf(
            '%s.%s IN (:%s)',
            $filterDataDto->getEntityAlias(),
            $filterDataDto->getProperty(),
            $parameter,
        ))->setParameter($parameter, ($this->relatedIds)($id), ArrayParameterType::STRING);
    }

    private static function id(mixed $value): ?Uuid
    {
        return is_string($value) && Uuid::isValid(trim($value)) ? Uuid::fromString(trim($value)) : null;
    }
}
