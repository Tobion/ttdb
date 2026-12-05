<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Standings\TeamTotals;
use App\Entity\Team;

/**
 * One row of a group's standings table.
 */
final readonly class StandingsEntry
{
    public function __construct(
        public int $rank,
        public Team $team,
        public TeamTotals $totals,
        public bool $withdrawn,
    ) {}
}
