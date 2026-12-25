<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

use App\Domain\Match\MatchScheduler;
use App\Domain\Match\MatchStatus;
use App\Entity\AppUser;
use App\Entity\TeamMatch;
use App\Entity\Venue;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cup teams arrange the date of their match themselves (SPEC §2.4 "Arranging the date"). Who may do so and when:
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
     * Enters a date the teams agreed on outside the app and tells them by e-mail; entering the current date and
     * venue again does nothing. Flushes.
     */
    public function enter(TeamMatch $match, \DateTimeImmutable $scheduledAt, ?Venue $venue, AppUser $by): void
    {
        $previous = $match->scheduledAt;

        if (
            MatchStatus::Scheduled === $match->status
            && $previous?->getTimestamp() === $scheduledAt->getTimestamp()
            && $match->venue?->id->toRfc4122() === $venue?->id->toRfc4122()
        ) {
            return;
        }

        $this->scheduler->agreeDate($match, $scheduledAt, $venue, $by);
        $this->entityManager->flush();
        $this->notifier->agreed($match, $previous, $by);
    }
}
