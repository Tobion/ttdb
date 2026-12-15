<?php

declare(strict_types=1);

namespace App\Domain\Reminder;

use App\Repository\TeamMatchRepository;
use App\Repository\TournamentGroupRepository;
use Psr\Clock\ClockInterface;

/**
 * Overdue results of the current seasons for the admin dashboard (SPEC §2.2): league and cup matches and tournament
 * groups more than 48 hours (WR 7.3) after their date with nothing entered, with their reminder status.
 */
final readonly class OverdueResults
{
    private const string DEADLINE = '-48 hours';

    public function __construct(
        private TeamMatchRepository $matches,
        private TournamentGroupRepository $groups,
        private ClockInterface $clock,
    ) {}

    /**
     * @return list<PendingResult> oldest first
     */
    public function all(): array
    {
        $before = $this->clock->now()->modify(self::DEADLINE);
        $results = [
            ...array_map(PendingResult::ofMatch(...), $this->matches->findOverdue($before)),
            ...array_map(PendingResult::ofGroup(...), $this->groups->findOverdue($before)),
        ];
        usort($results, static fn(PendingResult $a, PendingResult $b): int => $a->scheduledAt <=> $b->scheduledAt);

        return $results;
    }
}
