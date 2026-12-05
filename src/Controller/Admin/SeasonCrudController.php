<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Season\CurrentSeason;
use App\Entity\Season;
use App\Form\Admin\SeasonData;
use App\Form\Admin\SeasonType;
use App\Repository\SeasonRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

use function Symfony\Component\Translation\t;

/**
 * @extends DtoCrudController<Season, SeasonData>
 */
final class SeasonCrudController extends DtoCrudController
{
    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly CurrentSeason $currentSeason,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return Season::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('season.singular')
            ->setEntityLabelInPlural('season.plural')
            ->setHelp(Crud::PAGE_INDEX, 'season.current_help')
            ->setHelp(Crud::PAGE_NEW, 'season.current_form_help')
            ->setHelp(Crud::PAGE_EDIT, 'season.current_form_help')
            ->setDefaultSort(['startsOn' => 'DESC'])
            ->setSearchFields(['name']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'season.name');
        yield BooleanField::new('current', 'season.current')->renderAsSwitch(false);
        yield DateField::new('startsOn', 'season.starts_on');
        yield DateField::new('endsOn', 'season.ends_on');
        yield DateField::new('registrationDeadline', 'season.registration_deadline');
        yield DateField::new('lateRegistrationDeadline', 'season.late_registration_deadline');
        yield IntegerField::new('substituteLimit', 'season.substitute_limit');
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $makeCurrent = Action::new('makeCurrent', 'season.make_current', 'fa fa-star')
            ->linkToRoute('admin_season_make_current', fn(Season $season): array => [
                'id' => $season->id->toRfc4122(),
                'token' => $this->csrfTokenManager->getToken('make-current-' . $season->id->toRfc4122())->getValue(),
            ])
            ->renderAsForm()
            ->displayIf(static fn(Season $season): bool => !$season->current);

        return $actions->disable(Action::DELETE, Action::BATCH_DELETE)->add(Crud::PAGE_INDEX, $makeCurrent);
    }

    #[AdminRoute('/{id}/make-current', name: 'make_current', options: ['methods' => ['POST']])]
    public function makeCurrent(#[MapEntity(id: 'id')] Season $season, Request $request): Response
    {
        $token = $request->query->getString('token');

        if (!$this->isCsrfTokenValid('make-current-' . $season->id->toRfc4122(), $token)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->currentSeason->switchTo($season);
        $this->addFlash('success', t('season.made_current', ['%season%' => $season->name], domain: 'admin'));

        return $this->redirect($this->indexUrl());
    }

    #[Override]
    protected function formType(): string
    {
        return SeasonType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        $current = $this->seasons->findCurrent();
        $startYear = null === $current ? (int) date('Y') : $current->startYear + 1;

        return SeasonData::forNewSeason($startYear);
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return SeasonData::fromEntity($entity);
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
