<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\MatchDate\ActingTeam;
use App\Domain\MatchDate\MatchDateAgreement;
use App\Domain\MatchDate\MatchDateProposals;
use App\Domain\MatchDate\MatchDateWarnings;
use App\Domain\MatchDate\ProposalImpossible;
use App\Domain\MatchDate\ProposalStatus;
use App\Entity\AppUser;
use App\Entity\MatchDateProposal;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Form\Match\MatchDateData;
use App\Form\Match\MatchDateProposalData;
use App\Form\Match\MatchDateProposalType;
use App\Form\Match\MatchDateType;
use App\Query\MatchReportQuery;
use App\Security\Voter\MatchVoter;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

use function Symfony\Component\Translation\t;

/**
 * The teams agree on the date of their match (SPEC §2.4 "Arranging the date") or on another one (§2.2.5): propose dates
 * to the other team (answers: {@see MatchDateProposalController}) or, without a date, enter the one they agreed on.
 */
final class MatchDateController extends AbstractController
{
    public function __construct(
        private readonly MatchReportQuery $reports,
        private readonly MatchDateAgreement $agreement,
        private readonly MatchDateProposals $proposals,
        private readonly MatchDateWarnings $warnings,
        private readonly ClockInterface $clock,
    ) {}

    #[Route(
        '/match/{id}/dates',
        name: 'app_match_dates',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET', 'POST'],
    )]
    public function __invoke(
        #[MapEntity(id: 'id')]
        TeamMatch $match,
        Request $request,
        #[CurrentUser]
        ?AppUser $user,
    ): Response {
        if (!$this->isGranted(MatchVoter::VIEW, $match)) {
            throw $this->createNotFoundException('The bracket is not published yet.');
        }

        // Anonymous: to the login and back here.
        if (null === $user) {
            throw $this->createAccessDeniedException();
        }

        // E.g. from an older e-mail: meanwhile there is a result or the TK has set the date.
        if (!$this->isGranted(MatchVoter::ARRANGE_DATE, $match)) {
            $this->addFlash('error', t('match.date.not_allowed'));

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        $team = $this->isGranted(MatchVoter::PROPOSE_DATE, $match) ? ActingTeam::of($match, $user) : null;
        $open = $match->openDateProposal();
        $proposalData = MatchDateProposalData::forMatch(
            $match,
            null !== $open && true === $team?->id->equals($open->team->id) ? $open : null,
        );
        $proposalForm = null === $team ? null : $this->createForm(MatchDateProposalType::class, $proposalData, [
                'match' => $match,
            ]);
        // A match with a date is only moved by a request (SPEC §2.2.5).
        $dateForm = $match->hasValidDate()
            ? null
            : $this->createForm(MatchDateType::class, MatchDateData::forMatch($match), ['match' => $match]);
        $proposalForm?->handleRequest($request);
        $dateForm?->handleRequest($request);
        $saved = $this->save($match, $user, $team, $proposalForm, $dateForm);

        if (null !== $saved) {
            return $saved;
        }

        return $this->render('match/dates.html.twig', [
            'report' => $this->reports->forMatch($match),
            'team' => $team,
            'proposal' => $open,
            'now' => $this->clock->now(),
            'warnings' => null === $open ? [] : $this->warnings->of($open),
            // The answer the proposing team still has to react to
            'declined' => null === $open ? self::lastDeclined($match) : null,
            'proposal_form' => $proposalForm,
            'form' => $dateForm,
        ]);
    }

    /**
     * Saves the submitted form; null if there is none or it has errors.
     */
    private function save(
        TeamMatch $match,
        AppUser $user,
        ?Team $team,
        ?FormInterface $proposalForm,
        ?FormInterface $dateForm,
    ): ?RedirectResponse {
        $form = array_find(
            [$proposalForm, $dateForm],
            static fn(?FormInterface $form): bool => true === $form?->isSubmitted() && $form->isValid(),
        );

        if (null === $form) {
            return null;
        }

        /** @var MatchDateProposalData|MatchDateData $data */
        $data = $form->getData();

        try {
            if ($data instanceof MatchDateProposalData && null !== $team) {
                $this->proposals->propose($match, $team, $data->proposedDates(), $data->note, $user);
                $this->addFlash('success', t('match.proposal.sent'));

                return $this->redirectToRoute('app_match_dates', ['id' => $match->id]);
            }

            if ($data instanceof MatchDateData && null !== $data->scheduledAt) {
                $late = $match->isAfterDeadline($data->scheduledAt);
                $this->agreement->enter($match, $data->scheduledAt, $data->venue, $user);
                $this->addFlash(
                    'success',
                    $late
                        ? t('match.date.saved_after_deadline', ['%date%' => $match->playBy()?->format('d.m.Y')])
                        : t('match.date.saved'),
                );

                return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
            }
        } catch (ProposalImpossible $exception) {
            $this->addFlash('error', t('match.proposal.impossible.' . $exception->reason));

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        return null;
    }

    /**
     * The latest proposal if it was declined and its team still plays this match.
     */
    private static function lastDeclined(TeamMatch $match): ?MatchDateProposal
    {
        $last = $match->dateProposals->last();

        return $last instanceof MatchDateProposal
        && ProposalStatus::Declined === $last->status
        && in_array($last->team, [$match->homeTeam, $match->awayTeam], strict: true)
            ? $last
            : null;
    }
}
