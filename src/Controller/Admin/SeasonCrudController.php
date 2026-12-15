<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Rating\ClosingMode;
use App\Domain\Rating\EloRangeEditor;
use App\Domain\Rating\EloRangeTables;
use App\Domain\Rating\RatingImpossible;
use App\Domain\Rating\SeasonRatingClosing;
use App\Domain\Season\CurrentSeason;
use App\Entity\AppUser;
use App\Entity\Season;
use App\Form\Admin\EloRangesData;
use App\Form\Admin\EloRangesType;
use App\Form\Admin\RatingCloseData;
use App\Form\Admin\RatingCloseType;
use App\Form\Admin\SeasonData;
use App\Form\Admin\SeasonType;
use App\Repository\RegionRepository;
use App\Repository\SeasonRepository;
use App\Repository\TeamMatchRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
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
        private readonly RegionRepository $regions,
        private readonly TeamMatchRepository $matches,
        private readonly CurrentSeason $currentSeason,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly EloRangeTables $rangeTables,
        private readonly EloRangeEditor $rangeEditor,
        private readonly SeasonRatingClosing $closing,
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
        yield TextField::new('region.shortName', 'season.region')->setSortable(false);
        yield TextField::new('name', 'season.name');
        yield BooleanField::new('current', 'season.current')->renderAsSwitch(false);
        yield DateField::new('startsOn', 'season.starts_on');
        yield DateField::new('endsOn', 'season.ends_on');
        yield DateField::new('registrationDeadline', 'season.registration_deadline');
        yield DateField::new('lateRegistrationDeadline', 'season.late_registration_deadline');
        yield IntegerField::new('substituteLimit', 'season.substitute_limit');
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('region', 'season.region')->setFormTypeOption(
            'value_type_options.choice_label',
            'name',
        ));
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

        $eloRanges = Action::new(
            'eloRanges',
            'season.elo_ranges',
            'fa fa-chart-line',
        )->linkToRoute('admin_season_elo_ranges', static fn(Season $season): array => [
            'id' => $season->id->toRfc4122(),
        ]);
        $closeRatings = Action::new(
            'closeRatings',
            'season.close_ratings',
            'fa fa-lock',
        )->linkToRoute('admin_season_close_ratings', static fn(Season $season): array => [
            'id' => $season->id->toRfc4122(),
        ])->displayIf(fn(Season $season): bool => !$season->areRatingsClosed() && $this->closing->isClosable($season));

        return $actions->disable(Action::DELETE, Action::BATCH_DELETE)->add(Crud::PAGE_INDEX, $makeCurrent)->add(
            Crud::PAGE_INDEX,
            $eloRanges,
        )->add(Crud::PAGE_INDEX, $closeRatings);
    }

    /**
     * A season's Elo range table (SPEC §2.5): prefilled with the table in effect (own or inherited).
     */
    #[AdminRoute('/{id}/elo-ranges', name: 'elo_ranges', options: ['methods' => ['GET', 'POST']])]
    public function eloRanges(#[MapEntity(id: 'id')] Season $season, Request $request): Response
    {
        $data = EloRangesData::of($this->rangeTables->forSeason($season));
        $form = $this->createForm(EloRangesType::class, $data, [
            'csrf_token_id' => DtoCrudController::CSRF_TOKEN_ID,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->rangeEditor->save($season->startYear, $data->toTable());
            $this->addFlash('success', t('elo_range.saved', ['%season%' => $season->name], domain: 'admin'));

            return $this->redirect($this->indexUrl());
        }

        return $this->render(
            'admin/elo_ranges.html.twig',
            [
                'form' => $form,
                'season' => $season,
                'own' => $this->rangeTables->hasOwn($season),
                'back_url' => $this->indexUrl(),
            ],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    /**
     * Closes the season's Elo ratings (SPEC §2.5, §2.9): only the oldest not closed season of its region.
     */
    #[AdminRoute('/{id}/close-ratings', name: 'close_ratings', options: ['methods' => ['GET', 'POST']])]
    public function closeRatings(#[MapEntity(id: 'id')] Season $season, Request $request): Response
    {
        $next = $this->seasons->findNext($season);
        $canClassify = $this->closing->canClassify($season);
        $canFreeze = $this->closing->canFreeze($season);
        $data = new RatingCloseData();
        $data->classify = $canClassify;
        $data->freeze = $canFreeze;
        $form = $this->createForm(RatingCloseType::class, $data, [
            'csrf_token_id' => DtoCrudController::CSRF_TOKEN_ID,
            'can_classify' => $canClassify,
            'can_freeze' => $canFreeze,
            'next_season' => $next->name ?? '–',
            'season' => $season->name,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user = $this->getUser();

            try {
                $classify = $canClassify && $data->classify;
                $freeze = $canFreeze && $data->freeze;
                $count = $this->closing->close($season, $user instanceof AppUser ? $user : null, match (true) {
                    $classify && $freeze => ClosingMode::ClassifyAndFreeze,
                    $classify => ClosingMode::ClassifyOnly,
                    $freeze => ClosingMode::FreezeOnly,
                    default => ClosingMode::MarkOnly,
                });
                $this->addFlash('success', t(
                    'rating_close.done',
                    ['%season%' => $season->label, '%count%' => $count],
                    domain: 'admin',
                ));
            } catch (RatingImpossible $exception) {
                $this->addFlash('danger', t('rating.impossible_reason.' . $exception->reason, domain: 'admin'));
            }

            return $this->redirect($this->indexUrl());
        }

        $open = $canFreeze ? $this->matches->countOpenUntil($season->endsOn) : 0;

        return $this->render('admin/form.html.twig', [
            'form' => $form,
            'title' => t('rating_close.title', ['%season%' => $season->label], domain: 'admin'),
            'help' => t(
                0 === $open ? 'rating_close.help' : 'rating_close.help_open_matches',
                ['%season%' => $season->name, '%next%' => $next->name ?? '–', '%count%' => $open],
                domain: 'admin',
            ),
            'back_url' => $this->indexUrl(),
        ]);
    }

    #[AdminRoute('/{id}/make-current', name: 'make_current', options: ['methods' => ['POST']])]
    public function makeCurrent(#[MapEntity(id: 'id')] Season $season, Request $request): Response
    {
        $token = $request->query->getString('token');

        if (!$this->isCsrfTokenValid('make-current-' . $season->id->toRfc4122(), $token)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->currentSeason->switchTo($season);
        $this->addFlash('success', t('season.made_current', ['%season%' => $season->label], domain: 'admin'));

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
        // With a single region it is preselected, and the new season follows its current one.
        $regions = $this->regions->findAllOrdered();
        $region = 1 === count($regions) ? $regions[0] : null;
        $current = null === $region ? null : $this->seasons->findCurrentOf($region);
        $startYear = null === $current ? (int) date('Y') : $current->startYear + 1;

        return SeasonData::forNewSeason($region, $startYear);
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
