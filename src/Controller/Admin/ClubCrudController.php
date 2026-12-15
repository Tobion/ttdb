<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Club\ClubCreator;
use App\Domain\Club\ClubLogoStorage;
use App\Entity\Club;
use App\Form\Admin\ClubData;
use App\Form\Admin\ClubType;
use App\Repository\RegionRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Override;

/**
 * @extends DtoCrudController<Club, ClubData>
 */
final class ClubCrudController extends DtoCrudController
{
    public function __construct(
        private readonly ClubCreator $clubCreator,
        private readonly ClubLogoStorage $logos,
        private readonly RegionRepository $regions,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return Club::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('club.singular')
            ->setEntityLabelInPlural('club.plural')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name', 'shortName']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('region.shortName', 'club.region')->setSortable(false);
        yield TextField::new('name', 'club.name');
        yield TextField::new('shortName', 'club.short_name');
        yield TextField::new('slug', 'club.slug');
        yield ImageField::new('logo', 'club.logo')->setBasePath(ClubLogoStorage::PUBLIC_PATH)->onlyOnIndex();
        yield UrlField::new('homepage', 'club.homepage')->onlyOnIndex();
        yield IntegerField::new('legacyId', 'club.legacy_id')->onlyOnIndex();
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $publicPage = Action::new(
            'publicPage',
            'action.public_page',
            'fa fa-arrow-up-right-from-square',
        )->linkToUrl(fn(Club $club): string => $this->generateUrl('app_club_show', [
            'slug' => $club->slug,
        ]))->setHtmlAttributes(['target' => '_blank', 'rel' => 'noopener']);

        return $actions->disable(Action::DELETE, Action::BATCH_DELETE)->add(Crud::PAGE_INDEX, $publicPage);
    }

    #[Override]
    protected function formType(): string
    {
        return ClubType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        $data = new ClubData();
        // With a single region it is preselected.
        $regions = $this->regions->findAllOrdered();
        $data->region = 1 === count($regions) ? $regions[0] : null;

        return $data;
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('region', 'club.region')->setFormTypeOption(
            'value_type_options.choice_label',
            'name',
        ));
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return ClubData::fromEntity($entity);
    }

    #[Override]
    protected function formOptions(?object $entity): array
    {
        return ['has_logo' => null !== $entity?->logo];
    }

    #[Override]
    protected function createFromFormData(object $data): object
    {
        $club = $this->clubCreator->create(
            $data->region ?? throw new \LogicException('Validated form data is incomplete.'),
            (string) $data->name,
            (string) $data->shortName,
        );
        $data->applyTo($club, $this->logos);

        return $club;
    }

    #[Override]
    protected function updateFromFormData(object $entity, object $data): void
    {
        $data->applyTo($entity, $this->logos);
    }
}
