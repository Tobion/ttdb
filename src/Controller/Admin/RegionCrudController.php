<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Region;
use App\Form\Admin\RegionData;
use App\Form\Admin\RegionType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;

/**
 * The regions (SPEC §2.9): seasons and clubs belong to one. Not deletable – seasons and clubs refer to them.
 *
 * @extends DtoCrudController<Region, RegionData>
 */
final class RegionCrudController extends DtoCrudController
{
    #[Override]
    public static function getEntityFqcn(): string
    {
        return Region::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('region.singular')
            ->setEntityLabelInPlural('region.plural')
            ->setDefaultSort(['name' => 'ASC']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'region.name');
        yield TextField::new('shortName', 'region.short_name');
        yield TextField::new('slug', 'region.slug');
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    #[Override]
    protected function formType(): string
    {
        return RegionType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        return new RegionData();
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return RegionData::fromEntity($entity);
    }

    #[Override]
    protected function createFromFormData(object $data): object
    {
        return $data->createEntity();
    }

    #[Override]
    protected function updateFromFormData(object $entity, object $data): void
    {
        $data->applyTo($entity);
    }
}
