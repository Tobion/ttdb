<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Player\CurrentClassification;
use App\Domain\Player\RegistrationConfirmer;
use App\Domain\Player\RegistrationStatus;
use App\Entity\AppUser;
use App\Entity\Classification;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\BatchActionDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Override;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

use function Symfony\Component\Translation\t;

/**
 * Registration queue (Meldeliste, WR 27): the TK confirms registrations entered by the clubs, which
 * assigns licence numbers to new players. Registrations are created by the clubs (M4).
 *
 * @extends AbstractCrudController<PlayerRegistration>
 */
final class PlayerRegistrationCrudController extends AbstractCrudController
{
    /** @var array<string, array<string, Classification>> season id => player id => classification */
    private array $classificationsBySeason = [];

    public function __construct(
        private readonly RegistrationConfirmer $confirmer,
        private readonly CurrentClassification $currentClassification,
        private readonly EntityManagerInterface $entityManager,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {}

    /**
     * URL of the queue filtered to the pending registrations of a season.
     */
    public static function pendingUrl(AdminUrlGeneratorInterface $generator, Season $season): string
    {
        return $generator
            ->setController(self::class)
            ->setAction(Action::INDEX)
            ->set('filters', [
                'season' => ['comparison' => '=', 'value' => $season->id->toRfc4122()],
                'status' => ['comparison' => '=', 'value' => RegistrationStatus::Pending->value],
            ])
            ->generateUrl();
    }

    #[Override]
    public static function getEntityFqcn(): string
    {
        return PlayerRegistration::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('registration.singular')
            ->setEntityLabelInPlural('registration.plural')
            ->setDefaultSort(['registeredAt' => 'ASC'])
            ->setSearchFields(['player.person.lastName', 'player.person.firstName', 'player.licenceNumber'])
            ->askConfirmationOnBatchActions(false);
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
            ->leftJoin('entity.player', 'eagerPlayer')
            ->leftJoin('eagerPlayer.person', 'eagerPerson')
            ->leftJoin('entity.club', 'eagerClub')
            ->leftJoin('entity.season', 'eagerSeason')
            ->addSelect('eagerPlayer', 'eagerPerson', 'eagerClub', 'eagerSeason');
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('player.person.sortName', 'registration.player')->setSortable(false);
        yield IntegerField::new('player.licenceNumber', 'registration.licence_number')->setSortable(false);
        yield TextField::new('club.name', 'registration.club')->setSortable(false);
        yield TextField::new('season.label', 'registration.season')->setSortable(false);
        yield ChoiceField::new('status', 'registration.status')->setChoices([
            'registration.status_pending' => RegistrationStatus::Pending,
            'registration.status_confirmed' => RegistrationStatus::Confirmed,
        ])->renderAsBadges([
            RegistrationStatus::Pending->value => 'warning',
            RegistrationStatus::Confirmed->value => 'success',
        ]);
        yield TextField::new('classification', 'registration.classification')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue($this->formatClassification(...));
        yield DateTimeField::new('registeredAt', 'registration.registered_at');
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(SeasonFilter::new('season', 'registration.season'))->add(EntityFilter::new(
            'club',
            'registration.club',
        )->setFormTypeOption('value_type_options.choice_label', 'name'))->add(ChoiceFilter::new(
            'status',
            'registration.status',
        )->setChoices([
            'registration.status_pending' => RegistrationStatus::Pending->value,
            'registration.status_confirmed' => RegistrationStatus::Confirmed->value,
        ])->setFormTypeOption('value_type_options.choice_translation_domain', 'admin'));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $confirm = Action::new('confirm', 'registration.confirm', 'fa fa-check')
            ->linkToRoute('admin_player_registration_confirm', fn(PlayerRegistration $registration): array => [
                'id' => $registration->id->toRfc4122(),
                'token' => $this->csrfTokenManager->getToken('confirm-' . $registration->id->toRfc4122())->getValue(),
            ])
            ->renderAsForm()
            ->displayIf(static fn(PlayerRegistration $registration): bool => !$registration->confirmed);
        $confirmBatch = Action::new(
            'confirmBatch',
            'registration.confirm_selected',
            'fa fa-check-double',
        )->linkToCrudAction('confirmBatch');

        $history = Action::new(
            'history',
            'audit.history',
            'fa fa-clock-rotate-left',
        )->linkToUrl(fn(PlayerRegistration $registration): string => AuditLogCrudController::historyUrl(
            $this->adminUrlGenerator,
            $registration->id,
        ));

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, $confirm)
            ->add(Crud::PAGE_INDEX, $history)
            ->addBatchAction($confirmBatch);
    }

    #[AdminRoute('/{id}/confirm', name: 'confirm', options: ['methods' => ['POST']])]
    public function confirm(#[MapEntity(id: 'id')] PlayerRegistration $registration, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(
            'confirm-' . $registration->id->toRfc4122(),
            $request->query->getString('token'),
        )) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->confirmPending([$registration]);

        return $this->redirectBack($request);
    }

    #[AdminRoute('/confirm-batch', name: 'confirm_batch', options: ['methods' => ['POST']])]
    public function confirmBatch(BatchActionDto $batchActionDto, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(
            'ea-batch-action-confirmBatch-' . PlayerRegistration::class,
            $batchActionDto->getCsrfToken(),
        )) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->confirmPending($this->entityManager
            ->getRepository(PlayerRegistration::class)
            ->findBy([
                'id' => $batchActionDto->getEntityIds(),
            ]));

        return $this->redirectBack($request);
    }

    /**
     * @param list<PlayerRegistration> $registrations
     */
    private function confirmPending(array $registrations): void
    {
        $user = $this->getUser();
        $confirmed = 0;

        foreach ($registrations as $registration) {
            if ($registration->confirmed) {
                continue;
            }

            $this->confirmer->confirm($registration, $user instanceof AppUser ? $user : null);
            ++$confirmed;
        }

        $this->entityManager->flush();
        $this->addFlash('success', t('registration.confirmed', ['%count%' => $confirmed], domain: 'admin'));
    }

    private function formatClassification(mixed $value, PlayerRegistration $registration): string
    {
        // One query per season for the whole list instead of one per row.
        $this->classificationsBySeason[$registration
            ->season
            ->id
            ->toRfc4122()] ??= $this->currentClassification->ofSeason($registration->season);
        $classification =
            $this->classificationsBySeason[$registration->season->id->toRfc4122()][$registration
                ->player
                ->id
                ->toRfc4122()] ?? null;

        if (null === $classification) {
            return '–';
        }

        return $classification->provisional
            ? $classification->value . ' (provisorisch)'
            : (string) $classification->value;
    }

    private function redirectBack(Request $request): Response
    {
        $referer = $request->headers->get('referer');

        return $this->redirect(
            null !== $referer && str_starts_with($referer, $request->getSchemeAndHttpHost() . '/admin')
                ? $referer
                : $this->generateUrl('admin_player_registration_index'),
        );
    }
}
