<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use App\Form\Admin\CategoryData;
use App\Form\Admin\CategoryType;
use App\Form\Admin\CompetitionChoiceType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Override;

/**
 * Strength categories (league A, B, …; cup A, B).
 *
 * @extends DtoCrudController<Category, CategoryData>
 */
final class CategoryCrudController extends DtoCrudController
{
    #[Override]
    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('category.singular')
            ->setEntityLabelInPlural('category.plural')
            ->setDefaultSort(['competition' => 'DESC', 'sort' => 'ASC'])
            ->setSearchFields(['code', 'name']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('competitionLabel', 'category.competition')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(static fn(
                mixed $value,
                Category $category,
            ): string => CompetitionChoiceType::label($category->competition));
        yield TextField::new('code', 'category.code');
        yield TextField::new('name', 'category.name');
        yield IntegerField::new('sort', 'category.sort');
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('competition', 'category.competition')->setFormTypeOption(
            'value_type_options.choice_label',
            CompetitionChoiceType::label(...),
        ));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    #[Override]
    protected function formType(): string
    {
        return CategoryType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        return new CategoryData();
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return CategoryData::fromEntity($entity);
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
