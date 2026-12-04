<?php

declare(strict_types=1);

namespace App\Domain\Standings;

/**
 * Totals of one finished match as input for the standings (teams identified by any string id).
 */
final readonly class MatchSummary
{
    public function __construct(
        public string $homeTeam,
        public string $awayTeam,
        public int $homeGames,
        public int $awayGames,
        public int $homeSets = 0,
        public int $awaySets = 0,
        public int $homeBalls = 0,
        public int $awayBalls = 0,
    ) {}

    public function involvesOnly(array $teams): bool
    {
        return in_array($this->homeTeam, $teams, strict: true) && in_array($this->awayTeam, $teams, strict: true);
    }
}
