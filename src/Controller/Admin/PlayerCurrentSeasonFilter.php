<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\PlayerRegistration;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use EasyCorp\Bundle\EasyAdminBundle\Form\Filter\Type\BooleanFilterType;

/**
 * Yes/no filter of the player list: "yes" lists the players registered (pending or confirmed) in the current
 * season of any region (SPEC §2.9), "no" the others.
 */
final class PlayerCurrentSeasonFilter implements FilterInterface
{
    use FilterTrait;

    public static function new(string $propertyName, string $label): self
    {
        return new self()
            ->setFilterFqcn(self::class)
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setFormType(BooleanFilterType::class)
            ->setFormTypeOption('translation_domain', 'EasyAdminBundle')
            ->setFormTypeOption('mapped', false);
    }

    public function apply(
        QueryBuilder $queryBuilder,
        FilterDataDto $filterDataDto,
        ?FieldDto $fieldDto,
        EntityDto $entityDto,
    ): void {
        $condition = sprintf(
            'EXISTS (SELECT 1 FROM %s currentRegistration JOIN currentRegistration.season currentSeason'
            . ' WHERE currentRegistration.player = %s AND currentSeason.current = true)',
            PlayerRegistration::class,
            $filterDataDto->getEntityAlias(),
        );

        $queryBuilder->andWhere(true === $filterDataDto->getValue() ? $condition : sprintf('NOT %s', $condition));
    }
}
