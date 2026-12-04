<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Competition\CompetitionType;
use App\Entity\Competition;
use App\Form\Admin\CompetitionData;
use App\Form\Admin\CompetitionType as CompetitionFormType;
use App\Repository\SeasonRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;

/**
 * @extends DtoCrudController<Competition, CompetitionData>
 */
final class CompetitionCrudController extends DtoCrudController
{
    public function __construct(
        private readonly SeasonRepository $seasons,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return Competition::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('competition.singular')
            ->setEntityLabelInPlural('competition.plural')
            ->setDefaultSort(['season' => 'DESC', 'type' => 'DESC'])
            ->setSearchFields(['name']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('season.name', 'competition.season')->setSortable(false);
        yield TextField::new('name', 'competition.name');
        yield ChoiceField::new('type', 'competition.type')->setChoices([
            'competition.type_league' => CompetitionType::League,
            'competition.type_cup' => CompetitionType::Cup,
        ]);
        yield DateField::new('firstHalfFrom', 'competition.first_half_from')->hideOnIndex();
        yield DateField::new('firstHalfTo', 'competition.first_half_to')->hideOnIndex();
        yield DateField::new('secondHalfFrom', 'competition.second_half_from')->hideOnIndex();
        yield DateField::new('secondHalfTo', 'competition.second_half_to')->hideOnIndex();
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(SeasonFilter::new('season', 'competition.season'));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL)->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    #[Override]
    protected function formType(): string
    {
        return CompetitionFormType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        $data = new CompetitionData();
        $data->season = $this->seasons->findCurrent();
        $data->type = CompetitionType::League;
        $data->name = 'Mannschaftsmeisterschaft';

        return $data;
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return CompetitionData::fromEntity($entity);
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
