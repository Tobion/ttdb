<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\BlockedDate;
use App\Form\Admin\BlockedDateData;
use App\Form\Admin\BlockedDateType;
use App\Repository\SeasonRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;

/**
 * Periods without league matches (holidays, …), skipped by the schedule generator.
 *
 * @extends DtoCrudController<BlockedDate, BlockedDateData>
 */
final class BlockedDateCrudController extends DtoCrudController
{
    public function __construct(
        private readonly SeasonRepository $seasons,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return BlockedDate::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('blocked_date.singular')
            ->setEntityLabelInPlural('blocked_date.plural')
            ->setDefaultSort(['dateFrom' => 'ASC'])
            ->setSearchFields(['reason']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('season.label', 'blocked_date.season');
        yield DateField::new('dateFrom', 'blocked_date.date_from');
        yield DateField::new('dateTo', 'blocked_date.date_to');
        yield TextField::new('reason', 'blocked_date.reason');
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(SeasonFilter::new('season', 'blocked_date.season'));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::BATCH_DELETE);
    }

    #[Override]
    protected function formType(): string
    {
        return BlockedDateType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        $data = new BlockedDateData();
        $data->season = $this->seasons->findSoleCurrent();

        return $data;
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return BlockedDateData::fromEntity($entity);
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
