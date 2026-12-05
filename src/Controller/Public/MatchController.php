<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Match\Forfeit;
use App\Domain\Match\MatchReporter;
use App\Domain\Match\MatchScheduler;
use App\Domain\Match\Side;
use App\Entity\AppUser;
use App\Entity\MatchScoresheet;
use App\Entity\TeamMatch;
use App\Entity\Venue;
use App\Form\Match\MatchAdminData;
use App\Form\Match\MatchAdminType;
use App\Form\Match\MatchPlayerChoices;
use App\Form\Match\MatchReportData;
use App\Form\Match\MatchReportMapper;
use App\Form\Match\MatchReportType;
use App\Form\Match\ScoresheetImport;
use App\Form\Match\ScoresheetPrefillResult;
use App\Form\Match\ScoresheetUploadType;
use App\Query\MatchReportQuery;
use App\Security\Voter\MatchVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;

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
        private readonly MatchScheduler $scheduler,
        private readonly MatchReportMapper $mapper,
        private readonly MatchPlayerChoices $playerChoices,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly FormFactoryInterface $formFactory,
        private readonly ClockInterface $clock,
        private readonly ScoresheetImport $scoresheetImport,
    ) {}

    #[Route('', name: 'app_match_show', methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] TeamMatch $match): Response
    {
        return $this->render('match/show.html.twig', [
            'report' => $this->reports->forMatch($match),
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
        $prefill = $request->query->has('photo')
            ? self::prefill($request->getSession()->get(ScoresheetPrefillResult::sessionKey($match)))
            : null;
        $isTk = $this->isGranted(MatchVoter::EDIT, $match);

        if (!$isTk && !$this->isGranted(MatchVoter::REPORT, $match)) {
            throw $this->createAccessDeniedException('Only the TK can change an entered result.');
        }

        $players = $this->playerChoices->forMatch($match);
        $reportData = $prefill->data ?? MatchReportData::forMatch($match);
        $reportForm = $this->reportForm($match, $reportData, $players);
        $adminData = MatchAdminData::fromMatch($match);
        $adminForm = $isTk ? $this->formFactory->createNamed('match_admin', MatchAdminType::class, $adminData, [
                'venues' => $this->venues($match),
            ]) : null;

        $reportForm->handleRequest($request);
        $adminForm?->handleRequest($request);

        if (
            $reportForm->isSubmitted()
            && $reportForm->isValid()
            && $this->saveReport($match, $reportData, $reportForm, $players)
        ) {
            $request->getSession()->remove(ScoresheetPrefillResult::sessionKey($match));
            $this->addFlash('success', t('match.report_saved'));

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        if (
            null !== $adminForm
            && $adminForm->isSubmitted()
            && $adminForm->isValid()
            && $this->applyAdmin($match, $adminData, $adminForm)
        ) {
            $this->entityManager->flush();
            $this->addFlash('success', t('match.admin_saved'));

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        $submitted = $reportForm->isSubmitted() || null !== $adminForm && $adminForm->isSubmitted();

        return $this->render(
            'match/edit.html.twig',
            $this->editView($match, $reportForm, $adminForm, $prefill),
            new Response(status: $submitted ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    private static function prefill(mixed $stored): ?ScoresheetPrefillResult
    {
        return $stored instanceof ScoresheetPrefillResult ? $stored : null;
    }

    /**
     * @param array<string, array<string, array{player: \App\Entity\Player, label: string}>> $players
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
     * @param array<string, array<string, array{player: \App\Entity\Player, label: string}>> $players
     */
    private function saveReport(TeamMatch $match, MatchReportData $data, FormInterface $form, array $players): bool
    {
        $report = $this->mapper->toReport($match, $data, $form, $players);

        if (null === $report) {
            return false;
        }

        $isCorrection = $this->isGranted(MatchVoter::EDIT, $match) && $match->hasResult();
        $isCorrection
            ? $this->reporter->correct($match, $report, $this->user())
            : $this->reporter->enter($match, $report, $this->user());
        $this->entityManager->flush();

        return true;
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
            'scoresheet_form' => $this->scoresheetImport->isAvailable()
                ? $this->formFactory->createNamed('scoresheet', ScoresheetUploadType::class, options: [
                    'action' => $this->generateUrl('app_match_scoresheet', ['id' => $match->id]),
                ])
                : null,
            'scoresheets' => $this->entityManager->getRepository(MatchScoresheet::class)->findBy(['match' => $match], [
                'uploadedAt' => 'DESC',
            ]),
        ];
    }

    private function applyAdmin(TeamMatch $match, MatchAdminData $data, FormInterface $form): bool
    {
        if (MatchAdminData::STATUS_RESULT === $data->status && $match->games->isEmpty()) {
            $form->get('status')->addError(new FormError($this->translator->trans(
                'match.no_result_to_restore',
                [],
                'validators',
            )));

            return false;
        }

        $this->scheduler->reschedule($match, $data->scheduledAt, $data->venue, $this->user());
        $match->changePublicNote($data->publicNote);

        if ($data->status !== MatchAdminData::fromMatch($match)->status) {
            match ($data->status) {
                MatchAdminData::STATUS_RESULT => $match->restoreFromGames(),
                MatchAdminData::STATUS_SCHEDULED => $match->removeResult(),
                MatchAdminData::STATUS_POSTPONED => $match->postpone(),
                MatchAdminData::STATUS_CANCELLED => $match->cancel(),
                MatchAdminData::STATUS_FORFEIT_HOME => $match->forfeit(Forfeit::Home),
                MatchAdminData::STATUS_FORFEIT_AWAY => $match->forfeit(Forfeit::Away),
                default => $match->forfeit(Forfeit::Both),
            };
        }

        $match->markChangedByAdmin($this->user(), $this->clock->now());

        return true;
    }

    /**
     * @return list<Venue>
     */
    private function venues(TeamMatch $match): array
    {
        $venues = [];

        foreach ([$match->homeTeam, $match->awayTeam] as $team) {
            foreach ($team?->club->venues ?? [] as $venue) {
                $venues[$venue->id->toRfc4122()] = $venue;
            }
        }

        if (null !== $match->venue) {
            $venues[$match->venue->id->toRfc4122()] = $match->venue;
        }

        return array_values($venues);
    }

    private function user(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
    }
}
