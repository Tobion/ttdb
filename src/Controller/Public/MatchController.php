<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Match\Side;
use App\Domain\MatchDate\PairingAnnouncement;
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
use App\Form\Match\MatchReportEntry;
use App\Form\Match\ScoresheetPrefillResult;
use App\Form\Match\ScoresheetUploadForm;
use App\Query\MatchReportQuery;
use App\Repository\TeamMatchRepository;
use App\Security\Voter\MatchVoter;
use Doctrine\ORM\EntityManagerInterface;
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
        private readonly MatchReportEntry $reportEntry,
        private readonly MatchPlayerChoices $playerChoices,
        private readonly EntityManagerInterface $entityManager,
        private readonly FormFactoryInterface $formFactory,
        private readonly ScoresheetUploadForm $scoresheetUploadForm,
        private readonly PendingScoresheets $pendingScoresheets,
        private readonly MatchAdminChanges $adminChanges,
        private readonly PairingAnnouncement $pairings,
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

        if (!$isTk && !$this->isGranted(MatchVoter::REPORT, $match) && !$this->isGranted(MatchVoter::AMEND, $match)) {
            return $this->denyChange($match, $request);
        }

        $players = $this->playerChoices->forMatch($match);
        $reportData = $prefill->data ?? MatchReportData::forMatch($match);
        $reportForm = $this->reportEntry->form($match, $reportData, $players);
        $adminData = MatchAdminData::fromMatch($match);
        $adminForm = $isTk ? $this->formFactory->createNamed('match_admin', MatchAdminType::class, $adminData, [
                'venues' => MatchAdminChanges::venues($match),
            ]) : null;

        $reportForm->handleRequest($request);
        $adminForm?->handleRequest($request);

        if (
            $reportForm->isSubmitted()
            && $reportForm->isValid()
            && $this->saveReport($match, $reportData, $reportForm, $players, $pending)
        ) {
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
     * The user who entered the report submits a change after the 30 minutes: a message instead of an error
     * page. Everyone else may not change an entered result.
     */
    private function denyChange(TeamMatch $match, Request $request): Response
    {
        $user = $this->user();

        // Signed in from the hint on the match page, but not a player of the clubs: back to the match
        if (null !== $user && $request->isMethod('GET') && $this->isGranted(MatchVoter::REPORT_OPEN, $match)) {
            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        if (!$request->isMethod('POST') || null === $user || true !== $match->enteredBy?->id->equals($user->id)) {
            throw $this->createAccessDeniedException('The user may not enter or change this result.');
        }

        $this->addFlash('error', t('match.amend_expired'));

        return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
    }

    /**
     * Saves the report – from the photo the form was prefilled with: it becomes the match's photo; false if
     * the report has errors (added to the form). The flash tells the user who entered it until when they may
     * still change it.
     *
     * @param array<string, array<string, array{player: \App\Entity\Player, label: string, group: string}>> $players
     */
    private function saveReport(
        TeamMatch $match,
        MatchReportData $data,
        FormInterface $form,
        array $players,
        ?ScoresheetPrefillResult $photo,
    ): bool {
        $bracketUpdated = $this->reportEntry->save($match, $data, $form, $players, $photo);

        if (null === $bracketUpdated) {
            return false;
        }

        $until = $this->isGranted(MatchVoter::EDIT, $match) ? null : $match->amendableUntil();
        $this->addFlash(
            'success',
            null === $until
                ? t('match.report_saved')
                : t('match.report_saved_amendable', [
                    '%time%' => $until->format('H:i'),
                ]),
        );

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
        $this->pairings->resultChanged($match);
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
        // The user who entered the report changes it: until when, next to the photo it was saved with.
        $amending = !$this->isGranted(MatchVoter::EDIT, $match) && $this->isGranted(MatchVoter::AMEND, $match);

        return [
            'report' => $this->reports->forMatch($match),
            'positions' => [
                Side::Home->value => $match->competition->format->positions(Side::Home),
                Side::Away->value => $match->competition->format->positions(Side::Away),
            ],
            'form' => $reportForm,
            'admin_form' => $adminForm,
            'prefill' => $prefill,
            'amendable_until' => $amending ? $match->amendableUntil() : null,
            'saved_scoresheet' => $amending && null === $prefill
                ? $this->entityManager->getRepository(MatchScoresheet::class)->findOneBy(['match' => $match], [
                    'uploadedAt' => 'DESC',
                ])
                : null,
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

    private function user(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
    }
}
