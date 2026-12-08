<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\MatchStatus;
use App\Domain\Standings\MatchSummary;
use App\Domain\Standings\StandingsCalculator;
use App\Domain\Standings\StandingsRow;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Repository\TeamRepository;
use App\Repository\TypedResultsTrait;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Standings of a league group (SPEC §2.2): totals per match from SQL, ranking by the group's rule set.
 * Matches of a withdrawn team count 0:10 against it, played or not (WR 13.3).
 */
final readonly class StandingsQuery
{
    use TypedResultsTrait;

    public function __construct(
        private Connection $connection,
        private TeamRepository $teams,
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * @return list<StandingsEntry>
     */
    public function forGroup(MatchGroup $group): array
    {
        return $this->forGroups([$group])[$group->id->toRfc4122()];
    }

    /**
     * Standings of all groups of a league (categories and groups loaded in one query).
     *
     * @return array<string, list<StandingsEntry>> by group id
     */
    public function forLeague(Competition $league): array
    {
        $categories = self::resultsOf(
            $this->entityManager
                ->createQueryBuilder()
                ->select('c', 'g')
                ->from(Category::class, 'c')
                ->leftJoin('c.groups', 'g')
                ->andWhere('c.competition = :league')
                ->setParameter('league', $league)
                ->getQuery()
                ->getResult(),
            Category::class,
        );
        $groups = [];

        foreach ($categories as $category) {
            array_push($groups, ...$category->groups->toArray());
        }

        return $this->forGroups($groups);
    }

    /**
     * Standings of several groups: teams and match totals of all of them in one query each.
     *
     * @param list<MatchGroup> $groups
     *
     * @return array<string, list<StandingsEntry>> by group id
     */
    public function forGroups(array $groups): array
    {
        $teamsByGroup = [];

        foreach ($this->teams->findByGroupsWithClub($groups) as $team) {
            $teamsByGroup[$team->group?->id->toRfc4122() ?? ''][] = $team;
        }

        $totalsByGroup = [];

        foreach ($this->matchTotals($groups) as $row) {
            $totalsByGroup[$row['group_id']][] = $row;
        }

        $standings = [];

        foreach ($groups as $group) {
            $id = $group->id->toRfc4122();
            $standings[$id] = self::standings($group, $teamsByGroup[$id] ?? [], $totalsByGroup[$id] ?? []);
        }

        return $standings;
    }

    /**
     * @param list<Team> $teams
     * @param list<array{group_id: string, home_team_id: string, away_team_id: string, status: string, home_games: int|null, away_games: int|null, home_sets: int, away_sets: int, home_balls: int, away_balls: int}> $totals
     *
     * @return list<StandingsEntry>
     */
    private static function standings(MatchGroup $group, array $teams, array $totals): array
    {
        usort($teams, static fn(Team $a, Team $b): int => strnatcasecmp($a->name, $b->name));
        $byId = [];

        foreach ($teams as $team) {
            $byId[$team->id->toRfc4122()] = $team;
        }

        $withdrawn = array_keys(array_filter($byId, static fn(Team $team): bool => null !== $team->withdrawnAt));
        $maxGames = count($group->category->competition->format->games());
        $matches = [];

        foreach ($totals as $row) {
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
     * @param array{group_id: string, home_team_id: string, away_team_id: string, status: string, home_games: int|null, away_games: int|null, home_sets: int, away_sets: int, home_balls: int, away_balls: int} $row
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
     * @param list<MatchGroup> $groups
     *
     * @return list<array{group_id: string, home_team_id: string, away_team_id: string, status: string, home_games: int|null, away_games: int|null, home_sets: int, away_sets: int, home_balls: int, away_balls: int}>
     */
    private function matchTotals(array $groups): array
    {
        if ([] === $groups) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT
                m.group_id,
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
            WHERE m.group_id IN (:groups)
                AND m.home_team_id IS NOT NULL
                AND m.away_team_id IS NOT NULL
                AND m.status <> :cancelled
            SQL, [
            'groups' => array_map(static fn(MatchGroup $group): string => $group->id->toRfc4122(), $groups),
            'finished' => [MatchStatus::Played->value, MatchStatus::Forfeit->value],
            'cancelled' => MatchStatus::Cancelled->value,
        ], ['finished' => ArrayParameterType::STRING, 'groups' => ArrayParameterType::STRING]);

        return array_map(static fn(array $row): array => [
            'group_id' => (string) $row['group_id'],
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
