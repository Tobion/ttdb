<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Match\GameResult;
use App\Domain\Match\InvalidScore;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;

/**
 * The result of every game of a legacy match under its reconstructed lineup (PLAN M16): stored games as
 * played (set counts only), games against an absent position as walkovers, the game between two absent
 * positions as not played (WR 14: max. 7:3, both teams with two players max. 7:2).
 */
final class LegacyResults
{
    private const int SETS_TO_WIN = 3;

    /**
     * @param array<string, int> $lineup
     * @param list<LegacyGame> $singles
     *
     * @return array{array<int, GameResult>, list<int>} results by game number, games not stored between present
     *                                                  players (not played)
     */
    public static function of(MatchFormat $format, array $lineup, array $singles, ?LegacyGame $doubles): array
    {
        $stored = [];

        foreach ($singles as $game) {
            $stored[$game->home[0] . '-' . $game->away[0]] = $game;
        }

        $results = [];
        $missing = [];

        foreach ($format->games() as $definition) {
            if (2 === $definition->type->playersPerSide()) {
                $results[$definition->number] = self::doublesResult($format, $lineup, $doubles);

                if (null === $doubles && self::bothCanPlayDoubles($format, $lineup)) {
                    $missing[] = $definition->number;
                }

                continue;
            }

            $homePlayer = $lineup[$definition->homePositions[0]] ?? null;
            $awayPlayer = $lineup[$definition->awayPositions[0]] ?? null;
            $results[$definition->number] = match (true) {
                null === $homePlayer && null === $awayPlayer => GameResult::notPlayed(),
                null === $homePlayer => GameResult::walkover(Side::Away, self::SETS_TO_WIN),
                null === $awayPlayer => GameResult::walkover(Side::Home, self::SETS_TO_WIN),
                default => array_key_exists($homePlayer . '-' . $awayPlayer, $stored)
                    ? self::played($stored[$homePlayer . '-' . $awayPlayer])
                    : GameResult::notPlayed(),
            };

            if (
                null !== $homePlayer
                && null !== $awayPlayer
                && !array_key_exists($homePlayer . '-' . $awayPlayer, $stored)
            ) {
                $missing[] = $definition->number;
            }
        }

        return [$results, $missing];
    }

    /**
     * @param array<string, int> $lineup
     */
    private static function doublesResult(MatchFormat $format, array $lineup, ?LegacyGame $doubles): GameResult
    {
        if (null !== $doubles) {
            return self::played($doubles);
        }

        // Not stored: a side without two players can't play the doubles; with both complete it wasn't played.
        $home = self::present($format, $lineup, Side::Home) >= 2;
        $away = self::present($format, $lineup, Side::Away) >= 2;

        return match (true) {
            $home && !$away => GameResult::walkover(Side::Home, self::SETS_TO_WIN),
            $away && !$home => GameResult::walkover(Side::Away, self::SETS_TO_WIN),
            default => GameResult::notPlayed(),
        };
    }

    /**
     * @param array<string, int> $lineup
     */
    private static function bothCanPlayDoubles(MatchFormat $format, array $lineup): bool
    {
        return self::present($format, $lineup, Side::Home) >= 2 && self::present($format, $lineup, Side::Away) >= 2;
    }

    /**
     * @param array<string, int> $lineup
     */
    private static function present(MatchFormat $format, array $lineup, Side $side): int
    {
        return count(array_filter($format->positions($side), static fn(string $position): bool => array_key_exists(
            $position,
            $lineup,
        )));
    }

    /**
     * @throws LegacyDataProblem if the set count is no valid result
     */
    public static function played(LegacyGame $game): GameResult
    {
        try {
            return GameResult::fromSetCount($game->homeSets, $game->awaySets, self::SETS_TO_WIN);
        } catch (InvalidScore $exception) {
            throw new LegacyDataProblem(
                sprintf('Invalid set count %d:%d.', $game->homeSets, $game->awaySets),
                previous: $exception,
            );
        }
    }
}
