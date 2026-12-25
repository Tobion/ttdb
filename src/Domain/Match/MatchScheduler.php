<?php

declare(strict_types=1);

namespace App\Domain\Match;

use App\Entity\AppUser;
use App\Entity\MatchGroup;
use App\Entity\MatchScheduleChange;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\Venue;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Creates league pairings and changes date, time and venue of matches; date changes are kept as history
 * ("verschoben vom …", SPEC §2.2). The caller flushes.
 */
final readonly class MatchScheduler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function createLeagueMatch(
        MatchGroup $group,
        Team $home,
        Team $away,
        ?\DateTimeImmutable $scheduledAt,
        ?Venue $venue,
    ): TeamMatch {
        foreach ([$home, $away] as $team) {
            if (null === $team->group || !$team->group->id->equals($group->id)) {
                throw new \InvalidArgumentException(sprintf('%s does not play in %s.', $team->name, $group->name));
            }
        }

        $match = new TeamMatch($group->category->competition, $home, $away, $scheduledAt, $venue ?? $home->venue);
        $match->placeInGroup($group);
        $this->entityManager->persist($match);

        return $match;
    }

    public function reschedule(TeamMatch $match, ?\DateTimeImmutable $scheduledAt, ?Venue $venue, ?AppUser $by): void
    {
        $previous = $match->scheduledAt;
        $match->reschedule($scheduledAt, $venue);
        $this->recordChange($match, $previous, $by);
    }

    /**
     * Cup: the date the two teams agreed on (SPEC §2.4).
     */
    public function agreeDate(TeamMatch $match, \DateTimeImmutable $scheduledAt, ?Venue $venue, ?AppUser $by): void
    {
        $previous = $match->scheduledAt;
        $match->agreeDate($scheduledAt, $venue);
        $this->recordChange($match, $previous, $by);
    }

    private function recordChange(TeamMatch $match, ?\DateTimeImmutable $previous, ?AppUser $by): void
    {
        if ($previous?->getTimestamp() === $match->scheduledAt?->getTimestamp()) {
            return;
        }

        $this->entityManager->persist(
            new MatchScheduleChange($match, $previous, $match->scheduledAt, $by, $this->clock->now()),
        );
    }
}
