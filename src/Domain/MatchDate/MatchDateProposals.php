<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

use App\Domain\Match\MatchScheduler;
use App\Entity\AppUser;
use App\Entity\MatchDateOption;
use App\Entity\MatchDateProposal;
use App\Entity\Team;
use App\Entity\TeamMatch;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The teams of a league or cup match propose dates to each other (SPEC §2.2.5, §2.4). Who may do what:
 * {@see \App\Security\Voter\MatchVoter::PROPOSE_DATE}, {@see \App\Security\Voter\MatchDateProposalVoter}. Every change
 * locks the match, so of two people acting at the same time the second one sees what the first one did.
 */
final readonly class MatchDateProposals
{
    public function __construct(
        private MatchScheduler $scheduler,
        private MatchDateNotifier $notifier,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * Proposes dates to the other team; an open proposal of either team is replaced.
     *
     * @param list<ProposedDate> $dates at least one
     *
     * @throws ProposalImpossible the date can't be arranged any more
     */
    public function propose(TeamMatch $match, Team $team, array $dates, ?string $note, AppUser $by): MatchDateProposal
    {
        $proposal = $this->entityManager->wrapInTransaction(function () use (
            $match,
            $team,
            $dates,
            $note,
            $by,
        ): MatchDateProposal {
            $this->entityManager->refresh($match, LockMode::PESSIMISTIC_WRITE);

            if (!$match->isDateArrangeable()) {
                throw ProposalImpossible::matchClosed();
            }

            $now = $this->clock->now();
            $match->openDateProposal()?->replace($by, $now);
            // First, as only one proposal per match may be open (unique index; Doctrine inserts before it updates).
            $this->entityManager->flush();

            return $match->proposeDates($team, $dates, $note, $by, $now);
        });
        $this->notifier->proposed($proposal, $by);

        return $proposal;
    }

    /**
     * The other team chooses a date: it becomes the date of the match.
     *
     * @throws ProposalImpossible
     */
    public function accept(MatchDateOption $option, AppUser $by): void
    {
        $match = $option->proposal->match;
        $previous = null;
        $this->change($option->proposal, function (MatchDateProposal $proposal) use (
            $match,
            $option,
            $by,
            &$previous,
        ): void {
            $previous = $match->scheduledAt;
            $proposal->accept($option, $by, $this->clock->now());
            $this->scheduler->agreeDate($match, $option->startsAt, $option->venue, $by);
        });
        $this->notifier->agreed($match, $previous, $by, accepted: true);
    }

    /**
     * @throws ProposalImpossible
     */
    public function decline(MatchDateProposal $proposal, ?string $note, AppUser $by): void
    {
        $this->change($proposal, fn() => $proposal->decline($note, $by, $this->clock->now()));
        $this->notifier->declined($proposal, $by);
    }

    /**
     * @throws ProposalImpossible
     */
    public function withdraw(MatchDateProposal $proposal, AppUser $by): void
    {
        $this->change($proposal, fn() => $proposal->withdraw($by, $this->clock->now()));
        $this->notifier->withdrawn($proposal, $by);
    }

    /**
     * @param \Closure(MatchDateProposal): void $change
     */
    private function change(MatchDateProposal $proposal, \Closure $change): void
    {
        $this->entityManager->wrapInTransaction(function () use ($proposal, $change): void {
            $this->entityManager->refresh($proposal->match, LockMode::PESSIMISTIC_WRITE);
            $this->entityManager->refresh($proposal);

            if (!$proposal->isOpen()) {
                throw ProposalImpossible::closed();
            }

            if (!$proposal->match->isDateArrangeable()) {
                throw ProposalImpossible::matchClosed();
            }

            $change($proposal);
        });
    }
}
