<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Match\GameResult;
use App\Domain\Match\InvalidScore;
use App\Domain\Match\Side;

/**
 * Fills in the single game of a legacy match that was played but not stored (e.g. the doubles), from the
 * stored match totals: the games and sets the stored and derived games don't account for (PLAN M16).
 */
final class MissingGameInference
{
    private const int SETS_TO_WIN = 3;

    /**
     * @param array<int, GameResult> $results with the missing game counted as not played
     * @param list<int> $missing
     *
     * @return ?GameResult the missing game's result, null if the totals don't determine exactly one game
     */
    public static function infer(array $results, array $missing, LegacyTotals $totals): ?GameResult
    {
        if (1 !== count($missing)) {
            return null;
        }

        $counted = LegacyTotals::of($results);
        $winner = match ([$totals->homeGames - $counted->homeGames, $totals->awayGames - $counted->awayGames]) {
            [1, 0] => Side::Home,
            [0, 1] => Side::Away,
            default => null,
        };

        try {
            $result = GameResult::fromSetCount(
                $totals->homeSets - $counted->homeSets,
                $totals->awaySets - $counted->awaySets,
                self::SETS_TO_WIN,
            );
        } catch (InvalidScore) {
            return null;
        }

        return null !== $winner && $winner === $result->winner() ? $result : null;
    }
}
