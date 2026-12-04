<?php

declare(strict_types=1);

namespace App\Domain\Standings;

final readonly class StandingsRow
{
    public function __construct(
        public int $rank,
        public string $team,
        public TeamTotals $totals,
    ) {}
}
