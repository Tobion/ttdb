<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Cup\BracketBuilder;
use App\Domain\Match\Side;

/**
 * Places the cup matches of the old app in the seeded bracket (PLAN M16). The old app stored no bracket
 * positions and numbered the rounds inconsistently (byes and qualifying matches shifted them), but its
 * brackets were the standard seeded ones the new app builds (SPEC §2.4): so the round and slot of a match
 * follow from the seeds of its two teams – where their paths meet.
 *
 * - A match between the two semi-final losers in the final round is the match for 3rd place: slot 1 of
 *   the final round (the final is slot 0).
 * - The old app stored walkovers and pairings it filled in ahead alike as 0:0 without games: a 0:0 is a
 *   walkover for the team that went on to play a later round, otherwise it was not played.
 */
final class LegacyCupBracket
{
    public const int THIRD_PLACE_SLOT = 1;

    /**
     * @param int $teams number of seeded teams (seeds 1…n)
     * @param list<LegacyCupMatch> $matches
     *
     * @return array<int, LegacyCupPlacement> by event number; matches of unknown seeds are left out
     */
    public static function place(int $teams, array $matches): array
    {
        $slotOfSeed = BracketBuilder::firstRoundSlots(max(2, $teams));
        $positions = [];
        $lastPlayedRound = [];

        foreach ($matches as $match) {
            $home = $slotOfSeed[$match->homeSeed] ?? null;
            $away = $slotOfSeed[$match->awaySeed] ?? null;

            if (null === $home || null === $away || $match->homeSeed === $match->awaySeed) {
                continue;
            }

            // Same first-round slot: round 1; else the paths meet one round after their highest differing bit.
            $differing = $home ^ $away;
            $round = 0 === $differing ? 1 : 1 + strlen(decbin($differing));
            $positions[$match->event] = [$round, $home >> ($round - 1), $match];

            if ($match->isPlayed()) {
                $lastPlayedRound[$match->homeSeed] = max($lastPlayedRound[$match->homeSeed] ?? 0, $round);
                $lastPlayedRound[$match->awaySeed] = max($lastPlayedRound[$match->awaySeed] ?? 0, $round);
            }
        }

        $placements = array_map(static function (array $position) use ($lastPlayedRound): LegacyCupPlacement {
            [$round, $slot, $match] = $position;
            [$winner, $walkover] = self::outcome($match, $round, $lastPlayedRound);

            return new LegacyCupPlacement($round, $slot, $winner, $walkover);
        }, $positions);

        return self::withThirdPlace($matches, $placements, BracketBuilder::rounds(max(2, $teams)));
    }

    /**
     * @param array<int, int> $lastPlayedRound seed => last round with a played match
     *
     * @return array{?Side, bool} winner, walkover
     */
    private static function outcome(LegacyCupMatch $match, int $round, array $lastPlayedRound): array
    {
        if ($match->isPlayed()) {
            return [$match->homeGames > $match->awayGames ? Side::Home : Side::Away, false];
        }

        $homeWentOn = ($lastPlayedRound[$match->homeSeed] ?? 0) > $round;
        $awayWentOn = ($lastPlayedRound[$match->awaySeed] ?? 0) > $round;

        return match (true) {
            $homeWentOn && !$awayWentOn => [Side::Home, true],
            $awayWentOn && !$homeWentOn => [Side::Away, true],
            default => [null, false],
        };
    }

    /**
     * @param list<LegacyCupMatch> $matches
     * @param array<int, LegacyCupPlacement> $placements
     *
     * @return array<int, LegacyCupPlacement>
     */
    private static function withThirdPlace(array $matches, array $placements, int $rounds): array
    {
        $semiFinalLosers = [];

        foreach ($matches as $match) {
            $placement = $placements[$match->event] ?? null;

            if (null !== $placement && ($rounds - 1) === $placement->round && null !== $placement->winner) {
                $semiFinalLosers[] = Side::Home === $placement->winner ? $match->awaySeed : $match->homeSeed;
            }
        }

        foreach ($matches as $match) {
            $placement = $placements[$match->event] ?? null;
            $losers = [] === array_diff([$match->homeSeed, $match->awaySeed], $semiFinalLosers);

            if (null !== $placement && $rounds === $placement->round && $losers) {
                $placements[$match->event] = new LegacyCupPlacement(
                    $placement->round,
                    self::THIRD_PLACE_SLOT,
                    $placement->winner,
                    $placement->walkover,
                );
            }
        }

        return $placements;
    }
}
