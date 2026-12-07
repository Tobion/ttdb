<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * The table of a tournament group (SPEC §2.3, SFFS Ranglistenturnier): most wins first; two players level
 * → head-to-head, three and more → set ratio, then ball ratio of the games among them; still level → the
 * TK decides by lot (shared rank, marked). Games of players whose status is not "played" are annulled.
 * In the final, two level players are also compared by their sets and balls among them.
 */
final class GroupRanking
{
    /**
     * A regular round: points by rank.
     *
     * @param array<string, EntryStatus> $entries the group's entries by id
     * @param list<GroupGame> $games
     *
     * @return list<GroupStanding> ranked entries first, then those with annulled games
     */
    public static function rank(TournamentRule $rule, array $entries, array $games): array
    {
        return self::table($rule, $entries, $games, TieBreak::HeadToHead);
    }

    /**
     * The final: no points; two level players are compared by their sets and balls too.
     *
     * @param array<string, EntryStatus> $entries
     * @param list<GroupGame> $games
     *
     * @return list<GroupStanding>
     */
    public static function rankFinal(array $entries, array $games): array
    {
        return self::table(null, $entries, $games, TieBreak::Ratios);
    }

    /**
     * @param ?TournamentRule $rule null: no points (final)
     * @param array<string, EntryStatus> $entries
     * @param list<GroupGame> $games
     *
     * @return list<GroupStanding>
     */
    private static function table(?TournamentRule $rule, array $entries, array $games, TieBreak $twoLevel): array
    {
        $counting = array_map(
            strval(...),
            array_keys(array_filter($entries, static fn(EntryStatus $status): bool => $status->counts())),
        );
        $counted = array_values(array_filter(
            $games,
            static fn(GroupGame $game): bool => (
                in_array($game->home, $counting, strict: true) && in_array($game->away, $counting, strict: true)
            ),
        ));
        $standings = [];
        $rank = 1;

        foreach (self::byWins($counting, $counted) as $level) {
            foreach (self::breakTie($level, $counted, $twoLevel) as [$entry, $offset, $tied]) {
                $points = null === $rule ? 0 : $rule->points($rank + $offset, count($counting));
                $standings[] = new GroupStanding(
                    $entry,
                    RankingRecord::of($entry, $counted),
                    $rank + $offset,
                    $points,
                    $tied,
                );
            }

            $rank += count($level);
        }

        foreach (array_map(strval(...), array_keys($entries)) as $entry) {
            if (in_array($entry, $counting, strict: true)) {
                continue;
            }

            $standings[] = new GroupStanding($entry, RankingRecord::of($entry, $games), null, 0);
        }

        return $standings;
    }

    /**
     * @param list<string> $entries
     * @param list<GroupGame> $games
     *
     * @return list<list<string>> entries with the same number of wins, most wins first
     */
    private static function byWins(array $entries, array $games): array
    {
        $byWins = [];

        foreach ($entries as $entry) {
            $byWins[RankingRecord::of($entry, $games)->wins][] = $entry;
        }

        krsort($byWins);

        return array_values($byWins);
    }

    /**
     * Orders entries level on wins.
     *
     * @param list<string> $level
     * @param list<GroupGame> $games counted games of the group
     *
     * @return list<array{string, int, bool}> entry, rank offset within the level, still level (lot)
     */
    private static function breakTie(array $level, array $games, TieBreak $twoLevel): array
    {
        if (1 === count($level)) {
            return [[$level[0], 0, false]];
        }

        $among = array_values(array_filter(
            $games,
            static fn(GroupGame $game): bool => (
                in_array($game->home, $level, strict: true) && in_array($game->away, $level, strict: true)
            ),
        ));
        $winner = 2 === count($level) && TieBreak::HeadToHead === $twoLevel ? self::headToHeadWinner($among) : null;

        if (null !== $winner) {
            return [[$winner, 0, false], [$winner === $level[0] ? $level[1] : $level[0], 1, false]];
        }

        $records = [];

        foreach ($level as $entry) {
            $records[$entry] = RankingRecord::of($entry, $among);
        }

        return array_map(
            static fn(array $ranked): array => [$ranked['item'], $ranked['rank'] - 1, $ranked['tied']],
            TiedRanks::of($level, static fn(string $a, string $b): int => RankingRecord::compareRatios(
                $records[$a],
                $records[$b],
            )),
        );
    }

    /**
     * @param list<GroupGame> $games between the two
     */
    private static function headToHeadWinner(array $games): ?string
    {
        $winner = null;

        foreach ($games as $game) {
            $winner = $game->winner() ?? $winner;
        }

        return $winner;
    }
}
