<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Match\MatchReporter;
use App\Domain\Match\Side;
use App\Domain\Scoresheet\PendingScoresheets;
use App\Entity\AppUser;
use App\Entity\MatchScoresheet;
use App\Entity\TeamMatch;
use App\Form\Match\AdminChangeResult;
use App\Form\Match\MatchAdminChanges;
use App\Form\Match\MatchAdminData;
use App\Form\Match\MatchAdminType;
use App\Form\Match\MatchPlayerChoices;
use App\Form\Match\MatchReportData;
use App\Form\Match\MatchReportMapper;
use App\Form\Match\MatchReportType;
use App\Form\Match\ScoresheetPrefillResult;
use App\Form\Match\ScoresheetUploadForm;
use App\Query\MatchReportQuery;
use App\Repository\TeamMatchRepository;
use App\Security\Voter\MatchVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

use function Symfony\Component\Translation\t;

/**
 * The match page (SPEC §2.2.1): report for everyone; entering the report (logged-in users, while there
 * is no result) and corrections, status and date/venue (TK) in the same layout.
 */
#[Route('/match/{id}', requirements: ['id' => Requirement::UUID])]
final class MatchController extends AbstractController
{
    public function __construct(
        private readonly MatchReportQuery $reports,
        private readonly MatchReporter $reporter,
        private readonly MatchReportMapper $mapper,
        private readonly MatchPlayerChoices $playerChoices,
        private readonly EntityManagerInterface $entityManager,
        private readonly FormFactoryInterface $formFactory,
        private readonly ScoresheetUploadForm $scoresheetUploadForm,
        private readonly PendingScoresheets $pendingScoresheets,
        private readonly ClockInterface $clock,
        private readonly MatchAdminChanges $adminChanges,
        private readonly TeamMatchRepository $matches,
    ) {}

    #[Route('', name: 'app_match_show', methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] TeamMatch $match): Response
    {
        $this->denyUnlessVisible($match);

        return $this->render('match/show.html.twig', [
            'report' => $this->reports->forMatch($match),
            'scoresheet_form' => $this->scoresheetUploadForm->forMatch($match),
            // Photos of the paper form: names and handwriting, for logged-in users only (SPEC §2.2.4)
            'scoresheets' => $this->isGranted('ROLE_USER')
                ? $this->entityManager->getRepository(MatchScoresheet::class)->findBy(['match' => $match], [
                    'uploadedAt' => 'DESC',
                ])
                : [],
        ]);
    }

    #[Route('/edit', name: 'app_match_edit', methods: ['GET', 'POST'])]
    public function edit(#[MapEntity(id: 'id')] TeamMatch $match, Request $request): Response
    {
        // After a scoresheet photo upload (MatchScoresheetController): the prefilled form, until saved
        $this->denyUnlessVisible($match);
        $pending = $this->pendingScoresheets->find(
            $request->getSession(),
            $match->id,
            ScoresheetPrefillResult::class,
            $this->user(),
        );
        $prefill = $request->query->has('photo') ? $pending : null;
        $isTk = $this->isGranted(MatchVoter::EDIT, $match);
        // Games, players and sets in one query (form data, lineups)
        $this->matches->loadDetails($match);

        if (!$isTk && !$this->isGranted(MatchVoter::REPORT, $match)) {
            throw $this->createAccessDeniedException('Only the TK can change an entered result.');
        }

        $players = $this->playerChoices->forMatch($match);
        $reportData = $prefill->data ?? MatchReportData::forMatch($match);
        $reportForm = $this->reportForm($match, $reportData, $players);
        $adminData = MatchAdminData::fromMatch($match);
        $adminForm = $isTk ? $this->formFactory->createNamed('match_admin', MatchAdminType::class, $adminData, [
                'venues' => MatchAdminChanges::venues($match),
            ]) : null;

        $reportForm->handleRequest($request);
        $adminForm?->handleRequest($request);

        if (
            $reportForm->isSubmitted()
            && $reportForm->isValid()
            && $this->saveReport($match, $reportData, $reportForm, $players)
        ) {
            // The report was saved from the photo: the photo becomes the match's photo.
            if (null !== $pending) {
                $this->attachPhoto($match, $pending, $request);
            }

            $this->addFlash('success', t('match.report_saved'));

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        if (
            null !== $adminForm
            && $adminForm->isSubmitted()
            && $adminForm->isValid()
            && $this->saveAdminChanges($match, $adminData, $adminForm)
        ) {
            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        $submitted = $reportForm->isSubmitted() || null !== $adminForm && $adminForm->isSubmitted();

        return $this->render(
            'match/edit.html.twig',
            $this->editView($match, $reportForm, $adminForm, $prefill),
            new Response(status: $submitted ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    /**
     * @param array<string, array<string, array{player: \App\Entity\Player, label: string, group: string}>> $players
     */
    private function reportForm(TeamMatch $match, MatchReportData $data, array $players): FormInterface
    {
        return $this->formFactory->createNamed('match_report', MatchReportType::class, $data, [
            'format' => $match->competition->format,
            'home_players' => $this->playerChoices->choices($players[Side::Home->value]),
            'away_players' => $this->playerChoices->choices($players[Side::Away->value]),
        ]);
    }

    /**
     * Enters the report (or corrects it, for the TK); false if the data has errors (added to the form).
     *
     * @param array<string, array<string, array{player: \App\Entity\Player, label: string, group: string}>> $players
     */
    private function saveReport(TeamMatch $match, MatchReportData $data, FormInterface $form, array $players): bool
    {
        $report = $this->mapper->toReport($match, $data, $form, $players);

        if (null === $report) {
            return false;
        }

        $isCorrection = $this->isGranted(MatchVoter::EDIT, $match) && $match->hasResult();
        $bracketUpdated = $isCorrection
            ? $this->reporter->correct($match, $report, $this->user())
            : $this->reporter->enter($match, $report, $this->user());
        $this->entityManager->flush();

        if (!$bracketUpdated) {
            $this->warnBracketUnchanged();
        }

        return true;
    }

    /**
     * Applies the TK section; false if it has errors (added to the form).
     */
    private function saveAdminChanges(TeamMatch $match, MatchAdminData $data, FormInterface $form): bool
    {
        $result = $this->adminChanges->apply($match, $data, $form, $this->user());

        if (AdminChangeResult::Rejected === $result) {
            return false;
        }

        $this->entityManager->flush();
        $this->addFlash('success', t('match.admin_saved'));

        if (AdminChangeResult::AppliedBracketUnchanged === $result) {
            $this->warnBracketUnchanged();
        }

        return true;
    }

    /**
     * A corrected cup result whose next match was already played: the TK fixes the bracket by hand.
     */
    private function warnBracketUnchanged(): void
    {
        $this->addFlash('error', t('cup.bracket_unchanged'));
    }

    /**
     * @return array<string, mixed>
     */
    private function editView(
        TeamMatch $match,
        FormInterface $reportForm,
        ?FormInterface $adminForm,
        ?ScoresheetPrefillResult $prefill,
    ): array {
        return [
            'report' => $this->reports->forMatch($match),
            'positions' => [
                Side::Home->value => $match->competition->format->positions(Side::Home),
                Side::Away->value => $match->competition->format->positions(Side::Away),
            ],
            'form' => $reportForm,
            'admin_form' => $adminForm,
            'prefill' => $prefill,
        ];
    }

    /**
     * Cup matches of an unpublished bracket don't exist for the public (SPEC §2.4).
     */
    private function denyUnlessVisible(TeamMatch $match): void
    {
        if (!$this->isGranted(MatchVoter::VIEW, $match)) {
            throw $this->createNotFoundException('The bracket is not published yet.');
        }
    }

    private function attachPhoto(TeamMatch $match, ScoresheetPrefillResult $prefill, Request $request): void
    {
        $photo = $this->pendingScoresheets->complete($request->getSession(), $match->id, $prefill);

        if (null === $photo) {
            return;
        }

        $this->entityManager->persist(new MatchScoresheet($match, $photo, $this->user(), $this->clock->now()));
        $this->entityManager->flush();
    }

    private function user(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
    }
}
