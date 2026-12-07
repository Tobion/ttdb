<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * Ranking rule of a tournament (SPEC §2.3), like the league's rule set.
 */
enum TournamentRule: string
{
    /**
     * SFFS Ranglistenturnier: regular rounds award points by group rank, which add up; the last round is
     * the final of the best 6 per category, ranked on its own.
     */
    case SffsRanking = 'sffs_ranking';

    /** Players of a category in the final. */
    public const int FINALISTS = 6;

    /**
     * Points of a group rank in a regular round: max(6, group size) + 1 − rank (6…1; in a group of 7
     * every player gets 1 extra point, and so on).
     */
    public function points(int $rank, int $groupSize): int
    {
        return max(self::FINALISTS, $groupSize) + 1 - $rank;
    }

    /**
     * The final is the last round.
     */
    public function isFinal(int $roundNumber, int $roundCount): bool
    {
        return $roundNumber === $roundCount;
    }
}
