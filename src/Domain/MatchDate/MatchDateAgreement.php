<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

use App\Domain\Match\MatchScheduler;
use App\Domain\Match\MatchStatus;
use App\Entity\AppUser;
use App\Entity\TeamMatch;
use App\Entity\Venue;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The teams enter a date they agreed on outside the app – only as long as the match has none (SPEC §2.2.5, §2.4). Who may
 * do so:
 * {@see \App\Security\Voter\MatchVoter::ARRANGE_DATE}.
 */
final readonly class MatchDateAgreement
{
    public function __construct(
        private MatchScheduler $scheduler,
        private MatchDateNotifier $notifier,
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * Stores the date and tells the teams by e-mail; an open proposal ends. Entering the current date and venue again
     * does nothing.
     *
     * @throws ProposalImpossible the date can't be arranged any more
     */
    public function enter(TeamMatch $match, \DateTimeImmutable $scheduledAt, ?Venue $venue, AppUser $by): void
    {
        $previous = null;
        $changed = $this->entityManager->wrapInTransaction(function () use (
            $match,
            $scheduledAt,
            $venue,
            $by,
            &$previous,
        ): bool {
            $this->entityManager->refresh($match, LockMode::PESSIMISTIC_WRITE);

            if (!$match->isDateArrangeable()) {
                throw ProposalImpossible::matchClosed();
            }

            $previous = $match->scheduledAt;

            if (self::isCurrent($match, $scheduledAt, $venue)) {
                return false;
            }

            if ($match->hasValidDate()) {
                throw ProposalImpossible::dateSet();
            }

            $this->scheduler->agreeDate($match, $scheduledAt, $venue, $by);

            return true;
        });

        if ($changed) {
            $this->notifier->agreed($match, $previous, $by);
        }
    }

    private static function isCurrent(TeamMatch $match, \DateTimeImmutable $scheduledAt, ?Venue $venue): bool
    {
        return (
            MatchStatus::Scheduled === $match->status
            && $match->scheduledAt?->getTimestamp() === $scheduledAt->getTimestamp()
            && $match->venue?->id->toRfc4122() === $venue?->id->toRfc4122()
        );
    }
}
