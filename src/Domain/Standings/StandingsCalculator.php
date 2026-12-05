<?php

declare(strict_types=1);

namespace App\Domain\Standings;

/**
 * Ranks the teams of a group by its rule set (SPEC §2.2). Teams equal on all criteria share the rank
 * (e.g. 1, 2, 2, 4) and keep the order in which they were passed in (e.g. by name). Withdrawn teams are
 * placed last (WR 13.3).
 */
final class StandingsCalculator
{
    /**
     * @param list<string> $teams team ids
     * @param list<MatchSummary> $matches finished matches of the group
     * @param list<string> $withdrawn ids of withdrawn teams
     *
     * @return list<StandingsRow>
     */
    public static function calculate(RuleSet $rules, array $teams, array $matches, array $withdrawn = []): array
    {
        $totals = self::totals($rules, $teams, $matches);
        $keys = match ($rules) {
            RuleSet::Firmensport => self::firmensportKeys($rules, $totals, $matches),
            RuleSet::Stt => array_map(static fn(TeamTotals $total): array => [
                $total->points,
                $total->gameDifference,
                $total->setDifference,
                $total->ballDifference,
            ], $totals),
        };

        foreach ($keys as $team => $key) {
            $keys[$team] = [(int) !in_array($team, $withdrawn, strict: true), ...$key];
        }

        $order = $teams;
        usort($order, static fn(string $a, string $b): int => $keys[$b] <=> $keys[$a]);

        return array_map(
            static fn(string $team): StandingsRow => new StandingsRow(
                1 + count(array_filter($keys, static fn(array $key): bool => $key > $keys[$team])),
                $team,
                $totals[$team],
            ),
            $order,
        );
    }

    /**
     * Points first; teams with equal points are compared in a mini-table of their mutual matches
     * (computed once per group of equal points, WR 14.4).
     *
     * @param array<string, TeamTotals> $totals
     * @param list<MatchSummary> $matches
     *
     * @return array<string, list<int>>
     */
    private static function firmensportKeys(RuleSet $rules, array $totals, array $matches): array
    {
        $byPoints = [];

        foreach ($totals as $team => $total) {
            $byPoints[$total->points][] = $team;
        }

        $keys = [];

        foreach ($byPoints as $points => $tied) {
            $mutual = array_values(array_filter($matches, static fn(MatchSummary $match): bool => $match->involvesOnly(
                $tied,
            )));
            $miniTable = self::totals($rules, $tied, $mutual);

            foreach ($tied as $team) {
                $mini = $miniTable[$team];
                $keys[$team] = [$points, $mini->gameDifference, $mini->setDifference, $mini->ballDifference];
            }
        }

        return $keys;
    }

    /**
     * @param list<string> $teams
     * @param list<MatchSummary> $matches
     *
     * @return array<string, TeamTotals>
     */
    private static function totals(RuleSet $rules, array $teams, array $matches): array
    {
        $totals = [];

        foreach ($teams as $team) {
            $totals[$team] = new TeamTotals();
        }

        foreach ($matches as $match) {
            if (!array_key_exists($match->homeTeam, $totals) || !array_key_exists($match->awayTeam, $totals)) {
                continue;
            }

            $totals[$match->homeTeam]->add(
                [$match->homeGames, $match->awayGames, $rules->points($match->homeGames)],
                [$match->homeSets, $match->awaySets],
                [$match->homeBalls, $match->awayBalls],
            );
            $totals[$match->awayTeam]->add(
                [$match->awayGames, $match->homeGames, $rules->points($match->awayGames)],
                [$match->awaySets, $match->homeSets],
                [$match->awayBalls, $match->homeBalls],
            );
        }

        return $totals;
    }
}
