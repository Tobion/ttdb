<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Match\GameResult;

/**
 * A team match rebuilt from the stored games: who played at which position, the doubles players and the
 * result of every game of the format (played, walkover against an absent position, not played).
 */
final readonly class ReconstructedMatch
{
    /**
     * @param array<string, int> $lineup position (A, B, C, X, Y, Z) => licence number; absent positions left out
     * @param array{home: list<int>, away: list<int>} $doubles licence numbers of the doubles players
     * @param array<int, GameResult> $results game number => result
     * @param list<int> $missing games between present players without a stored result (counted as not played)
     * @param list<int> $inferred games not stored but inferred from the stored match totals
     * @param list<int> $repeated games not stored, another single stored twice instead: its score taken
     */
    public function __construct(
        public array $lineup,
        public array $doubles,
        public array $results,
        public array $missing = [],
        public array $inferred = [],
        public array $repeated = [],
    ) {}
}
