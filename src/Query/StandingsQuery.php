<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\MatchStatus;
use App\Domain\Standings\MatchSummary;
use App\Domain\Standings\StandingsCalculator;
use App\Domain\Standings\StandingsRow;
use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Repository\TeamRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Standings of a league group (SPEC §2.2): totals per match from SQL, ranking by the group's rule set.
 * Matches of a withdrawn team count 0:10 against it, played or not (WR 13.3).
 */
final readonly class StandingsQuery
{
    public function __construct(
        private Connection $connection,
        private TeamRepository $teams,
    ) {}

    /**
     * @return list<StandingsEntry>
     */
    public function forGroup(MatchGroup $group): array
    {
        $teams = $this->teams->findBy(['group' => $group]);
        usort($teams, static fn(Team $a, Team $b): int => strnatcasecmp($a->name, $b->name));
        $byId = [];

        foreach ($teams as $team) {
            $byId[$team->id->toRfc4122()] = $team;
        }

        $withdrawn = array_keys(array_filter($byId, static fn(Team $team): bool => null !== $team->withdrawnAt));
        $maxGames = count($group->category->competition->format->games());
        $matches = [];

        foreach ($this->matchTotals($group) as $row) {
            $summary = self::summary($row, $withdrawn, $maxGames);

            if (null !== $summary) {
                $matches[] = $summary;
            }
        }

        return array_map(
            static fn(StandingsRow $row): StandingsEntry => new StandingsEntry(
                $row->rank,
                $byId[$row->team],
                $row->totals,
                in_array($row->team, $withdrawn, strict: true),
            ),
            StandingsCalculator::calculate($group->ruleSet, array_keys($byId), $matches, $withdrawn),
        );
    }

    /**
     * @param array{home_team_id: string, away_team_id: string, status: string, home_games: int|null, away_games: int|null, home_sets: int, away_sets: int, home_balls: int, away_balls: int} $row
     * @param list<string> $withdrawn
     */
    private static function summary(array $row, array $withdrawn, int $maxGames): ?MatchSummary
    {
        [$home, $away] = [$row['home_team_id'], $row['away_team_id']];
        $homeWithdrawn = in_array($home, $withdrawn, strict: true);
        $awayWithdrawn = in_array($away, $withdrawn, strict: true);

        if ($homeWithdrawn || $awayWithdrawn) {
            return new MatchSummary($home, $away, $homeWithdrawn ? 0 : $maxGames, $awayWithdrawn ? 0 : $maxGames);
        }

        if (null === $row['home_games'] || null === $row['away_games']) {
            return null;
        }

        return new MatchSummary(
            $home,
            $away,
            $row['home_games'],
            $row['away_games'],
            $row['home_sets'],
            $row['away_sets'],
            $row['home_balls'],
            $row['away_balls'],
        );
    }

    /**
     * Finished matches with their set and ball totals, plus every match of a withdrawn team.
     *
     * @return list<array{home_team_id: string, away_team_id: string, status: string, home_games: int|null, away_games: int|null, home_sets: int, away_sets: int, home_balls: int, away_balls: int}>
     */
    private function matchTotals(MatchGroup $group): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT
                m.home_team_id,
                m.away_team_id,
                m.status,
                CASE WHEN m.status IN (:finished) THEN m.home_games END AS home_games,
                CASE WHEN m.status IN (:finished) THEN m.away_games END AS away_games,
                COALESCE(g.home_sets, 0) AS home_sets,
                COALESCE(g.away_sets, 0) AS away_sets,
                COALESCE(b.home_balls, 0) AS home_balls,
                COALESCE(b.away_balls, 0) AS away_balls
            FROM team_match m
            LEFT JOIN (
                SELECT match_id, SUM(home_sets) AS home_sets, SUM(away_sets) AS away_sets
                FROM game
                GROUP BY match_id
            ) g ON g.match_id = m.id
            LEFT JOIN (
                SELECT g.match_id, SUM(s.home_points) AS home_balls, SUM(s.away_points) AS away_balls
                FROM game_set s
                JOIN game g ON g.id = s.game_id
                GROUP BY g.match_id
            ) b ON b.match_id = m.id
            WHERE m.group_id = :group
                AND m.home_team_id IS NOT NULL
                AND m.away_team_id IS NOT NULL
                AND m.status <> :cancelled
            SQL, [
            'group' => $group->id->toRfc4122(),
            'finished' => [MatchStatus::Played->value, MatchStatus::Forfeit->value],
            'cancelled' => MatchStatus::Cancelled->value,
        ], ['finished' => ArrayParameterType::STRING]);

        return array_map(static fn(array $row): array => [
            'home_team_id' => (string) $row['home_team_id'],
            'away_team_id' => (string) $row['away_team_id'],
            'status' => (string) $row['status'],
            'home_games' => null === $row['home_games'] ? null : (int) $row['home_games'],
            'away_games' => null === $row['away_games'] ? null : (int) $row['away_games'],
            'home_sets' => (int) $row['home_sets'],
            'away_sets' => (int) $row['away_sets'],
            'home_balls' => (int) $row['home_balls'],
            'away_balls' => (int) $row['away_balls'],
        ], $rows);
    }
}
