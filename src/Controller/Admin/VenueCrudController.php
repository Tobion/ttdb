<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Venue\VenueCreator;
use App\Entity\Club;
use App\Entity\Venue;
use App\Form\Admin\VenueAdminData;
use App\Form\Admin\VenueAdminType;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TimeField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Override;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * All venues of all clubs (clubs maintain their own in the club admin). Venues are deactivated, not
 * deleted: matches refer to them.
 *
 * @extends DtoCrudController<Venue, VenueAdminData>
 */
final class VenueCrudController extends DtoCrudController
{
    public function __construct(
        private readonly VenueCreator $venueCreator,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return Venue::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('venue.singular')
            ->setEntityLabelInPlural('venue.plural')
            ->setDefaultSort(['club' => 'ASC', 'name' => 'ASC'])
            ->setSearchFields(['name', 'address.city', 'club.name', 'club.shortName']);
    }

    /**
     * The list's associations in one query instead of one per row.
     */
    #[\Override]
    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters,
    ): QueryBuilder {
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->leftJoin('entity.club', 'eagerClub')
            ->addSelect('eagerClub');
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('club.shortName', 'venue.club');
        yield TextField::new('name', 'venue.name');
        yield TextField::new('address.city', 'venue.city')->setSortable(false);
        yield TextField::new('weekdayLabel', 'venue.weekday')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(fn(mixed $value, Venue $venue): string => $this->translator->trans('weekday.'
            . $venue->weekday->value));
        yield TimeField::new('defaultStartTime', 'venue.start_time')->setFormat('HH:mm');
        yield IntegerField::new('maxParallelMatches', 'venue.max_parallel_matches');
        yield BooleanField::new('active', 'venue.active')->renderAsSwitch(false);
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('club', 'venue.club')->setFormTypeOption(
            'value_type_options.choice_label',
            'name',
        ))->add(BooleanFilter::new('active', 'venue.active'));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $publicPage = Action::new('publicPage', 'action.public_page', 'fa fa-arrow-up-right-from-square')->linkToUrl(
            fn(Venue $venue): string => (
                $this->generateUrl('app_club_show', ['slug' => $venue->club->slug])
                . '#venue-'
                . $venue->id->toRfc4122()
            ),
        )->setHtmlAttributes(['target' => '_blank', 'rel' => 'noopener']);

        return $actions->disable(Action::DELETE, Action::BATCH_DELETE)->add(Crud::PAGE_INDEX, $publicPage);
    }

    #[Override]
    protected function formType(): string
    {
        return VenueAdminType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        return new VenueAdminData();
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return VenueAdminData::fromEntity($entity);
    }

    #[Override]
    protected function createFromFormData(object $data): object
    {
        $club = $data->club;
        \assert($club instanceof Club, description: 'validated: club chosen');
        $venue = $this->venueCreator->create(
            $club,
            (string) $data->venue->name,
            $data->venue->weekdayValue(),
            $data->venue->startTime(),
        );
        $data->venue->applyTo($venue);

        return $venue;
    }

    #[Override]
    protected function updateFromFormData(object $entity, object $data): void
    {
        $data->venue->applyTo($entity);
    }
}
