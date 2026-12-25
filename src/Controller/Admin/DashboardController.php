<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Player\RegistrationStatus;
use App\Domain\Reminder\OverdueResults;
use App\Entity\Season;
use App\Query\ScoresheetUsageQuery;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\SeasonRepository;
use App\Repository\TeamMatchRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;

/**
 * TK administration (ROLE_TK, see access_control). Texts use the "admin" translation domain.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly PlayerRegistrationRepository $registrations,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly ScoresheetUsageQuery $scoresheetUsage,
        private readonly OverdueResults $overdueResults,
        private readonly TeamMatchRepository $matches,
        private readonly ClockInterface $clock,
        #[Autowire(env: 'bool:TEST_SITE')]
        private readonly bool $testSite,
    ) {}

    #[Override]
    public function configureAssets(): Assets
    {
        return parent::configureAssets()->addCssFile('styles/admin.css');
    }

    #[Override]
    public function index(): Response
    {
        // The current season of every region (SPEC §2.9) with its registrations to confirm.
        $current = array_map(fn(Season $season): array => [
            'season' => $season,
            'pending_registrations' => $this->registrations->count([
                'season' => $season,
                'status' => RegistrationStatus::Pending,
            ]),
            'pending_registrations_url' => PlayerRegistrationCrudController::pendingUrl(
                $this->adminUrlGenerator->unsetAll(),
                $season,
            ),
        ], $this->seasons->findAllCurrent());

        return $this->render('admin/dashboard.html.twig', [
            'current_seasons' => $current,
            'overdue_results' => $this->overdueResults->all(),
            'undated_cup_matches' => $this->matches->findCupMatchesWithoutDate(),
            'now' => $this->clock->now(),
            'scoresheets' => [
                'recent' => $this->scoresheetUsage->since($this->clock->now()->modify('-30 days')),
                'total' => $this->scoresheetUsage->since(null),
            ],
            'new_season_url' => $this->adminUrlGenerator
                ->unsetAll()
                ->setController(SeasonCrudController::class)
                ->setAction(Action::NEW)
                ->generateUrl(),
        ]);
    }

    #[Override]
    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle($this->testSite ? 'Firmensport TT (Test)' : 'Firmensport TT')
            ->setFaviconPath('favicon.svg')
            ->setTranslationDomain('admin');
    }

    #[Override]
    public function configureCrud(): Crud
    {
        return Crud::new()
            ->setDateFormat('dd.MM.yyyy')
            ->setDateTimeFormat('dd.MM.yyyy HH:mm')
            ->setTimezone('Europe/Zurich')
            ->setPaginatorPageSize(50);
    }

    #[Override]
    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('menu.dashboard', 'fa fa-home');
        yield MenuItem::linkToRoute('menu.guide', 'fa fa-book', 'admin_guide_index');

        yield MenuItem::section('menu.section.season');
        yield MenuItem::linkTo(RegionCrudController::class, 'menu.regions', 'fa fa-map');
        yield MenuItem::linkTo(SeasonCrudController::class, 'menu.seasons', 'fa fa-calendar');
        yield MenuItem::linkTo(BlockedDateCrudController::class, 'menu.blocked_dates', 'fa fa-calendar-xmark');

        yield MenuItem::section('menu.section.competitions');
        yield MenuItem::linkTo(CompetitionCrudController::class, 'menu.competitions', 'fa fa-trophy');
        yield MenuItem::linkTo(CategoryCrudController::class, 'menu.categories', 'fa fa-layer-group');
        yield MenuItem::linkTo(MatchGroupCrudController::class, 'menu.groups', 'fa fa-table-cells');
        yield MenuItem::linkTo(TeamCrudController::class, 'menu.teams', 'fa fa-people-group');
        yield MenuItem::linkTo(TeamMatchCrudController::class, 'menu.matches', 'fa fa-calendar-days');
        yield MenuItem::linkTo(TournamentRoundCrudController::class, 'menu.tournament_rounds', 'fa fa-ranking-star');

        yield MenuItem::section('menu.section.players');
        yield MenuItem::linkTo(PlayerRegistrationCrudController::class, 'menu.registrations', 'fa fa-clipboard-check');
        yield MenuItem::linkTo(PlayerCrudController::class, 'menu.players', 'fa fa-table-tennis-paddle-ball');

        yield MenuItem::section('menu.section.clubs');
        yield MenuItem::linkTo(ClubCrudController::class, 'menu.clubs', 'fa fa-building');
        yield MenuItem::linkTo(VenueCrudController::class, 'menu.venues', 'fa fa-location-dot');
        yield MenuItem::linkTo(PersonCrudController::class, 'menu.persons', 'fa fa-address-book');
        yield MenuItem::linkTo(AppUserCrudController::class, 'menu.accounts', 'fa fa-user-lock');
        yield MenuItem::linkTo(AuditLogCrudController::class, 'menu.audit_log', 'fa fa-clock-rotate-left');

        yield MenuItem::section('menu.section.website');
        yield MenuItem::linkTo(ContentBlockCrudController::class, 'menu.content', 'fa fa-file-lines');
        yield MenuItem::linkToUrl('menu.website', 'fa fa-globe', $this->generateUrl('app_home'));
    }
}
