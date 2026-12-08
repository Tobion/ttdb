<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\MatchStatus;
use App\Domain\Player\RegistrationStatus;
use App\Entity\Season;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The figures of the season overview: registered players and their clubs, per competition its teams or player
 * entries, matches (all and finished) and rounds, teams per league group, teams or players per category, and
 * the cup winners. A fixed number of queries, whatever the number of competitions, groups and categories.
 */
final readonly class SeasonOverviewQuery
{
    private const array FINISHED = [MatchStatus::Played->value, MatchStatus::Forfeit->value];

    private const string COMPETITIONS = <<<'SQL'
        SELECT c.id,
            (SELECT COUNT(*) FROM team t WHERE t.competition_id = c.id AND t.withdrawn_at IS NULL) AS teams,
            (SELECT COUNT(*) FROM tournament_entry e WHERE e.competition_id = c.id) AS entries,
            (SELECT COUNT(*) FROM team_match m WHERE m.competition_id = c.id
                AND m.home_team_id IS NOT NULL AND m.away_team_id IS NOT NULL AND m.status <> :cancelled) AS matches,
            (SELECT COUNT(*) FROM team_match m WHERE m.competition_id = c.id AND m.status IN (:finished)) AS finished,
            (SELECT COUNT(*) FROM tournament_round r WHERE r.competition_id = c.id) AS rounds,
            registered.players, registered.clubs
        FROM (
            SELECT COUNT(*) AS players, COUNT(DISTINCT club_id) AS clubs
            FROM player_registration
            WHERE season_id = :season AND status = :confirmed
        ) registered
        LEFT JOIN competition c ON c.season_id = :season
        SQL;

    private const string PER_GROUP_AND_CATEGORY = <<<'SQL'
        SELECT 'group' AS kind, t.group_id AS id, COUNT(*) AS n
        FROM team t JOIN competition c ON c.id = t.competition_id
        WHERE c.season_id = :season AND t.group_id IS NOT NULL AND t.withdrawn_at IS NULL
        GROUP BY t.group_id
        UNION ALL
        SELECT 'category', t.category_id, COUNT(*)
        FROM team t JOIN competition c ON c.id = t.competition_id
        WHERE c.season_id = :season AND c.type = 'cup' AND t.category_id IS NOT NULL AND t.withdrawn_at IS NULL
        GROUP BY t.category_id
        UNION ALL
        SELECT 'category', e.category_id, COUNT(*)
        FROM tournament_entry e JOIN competition c ON c.id = e.competition_id
        WHERE c.season_id = :season AND e.category_id IS NOT NULL
        GROUP BY e.category_id
        SQL;

    /** The final of each cup category (slot 0 of its last round) once it has a result. */
    private const string CUP_FINALS = <<<'SQL'
        SELECT m.category_id, m.home_games, m.away_games,
            hc.short_name || ' ' || ht.number AS home, ac.short_name || ' ' || at.number AS away
        FROM team_match m
        JOIN competition c ON c.id = m.competition_id
        JOIN team ht ON ht.id = m.home_team_id JOIN club hc ON hc.id = ht.club_id
        JOIN team at ON at.id = m.away_team_id JOIN club ac ON ac.id = at.club_id
        WHERE c.season_id = :season AND c.type = 'cup' AND m.bracket_slot = 0 AND m.status IN (:finished)
            AND m.cup_round = (SELECT MAX(x.cup_round) FROM team_match x WHERE x.category_id = m.category_id)
        SQL;

    public function __construct(
        private Connection $connection,
    ) {}

    public function forSeason(Season $season): SeasonOverview
    {
        $id = $season->id->toRfc4122();
        [$competitions, $players, $clubs] = $this->competitions($id);
        [$perGroup, $perCategory] = $this->perGroupAndCategory($id);

        return new SeasonOverview($players, $clubs, $competitions, $perGroup, $perCategory, $this->cupWinners($id));
    }

    /**
     * @return array{array<string, array{teams: int, entries: int, matches: int, finished: int, rounds: int}>, int, int}
     *     figures by competition id, registered players, their clubs
     */
    private function competitions(string $season): array
    {
        $competitions = [];
        $players = 0;
        $clubs = 0;
        $rows = $this->connection->fetchAllAssociative(
            self::COMPETITIONS,
            [
                'season' => $season,
                'finished' => self::FINISHED,
                'cancelled' => MatchStatus::Cancelled->value,
                'confirmed' => RegistrationStatus::Confirmed->value,
            ],
            ['finished' => ArrayParameterType::STRING],
        );

        // One row per competition (one without competition if the season has none), each with the season's
        // registered players and their clubs.
        foreach ($rows as $row) {
            $players = (int) $row['players'];
            $clubs = (int) $row['clubs'];

            if (null !== $row['id']) {
                $competitions[(string) $row['id']] = [
                    'teams' => (int) $row['teams'],
                    'entries' => (int) $row['entries'],
                    'matches' => (int) $row['matches'],
                    'finished' => (int) $row['finished'],
                    'rounds' => (int) $row['rounds'],
                ];
            }
        }

        return [$competitions, $players, $clubs];
    }

    /**
     * @return array{array<string, int>, array<string, int>} teams by group id, teams or players by category id
     */
    private function perGroupAndCategory(string $season): array
    {
        $counts = ['group' => [], 'category' => []];

        foreach ($this->connection->fetchAllAssociative(self::PER_GROUP_AND_CATEGORY, ['season' => $season]) as $row) {
            $counts['group' === $row['kind'] ? 'group' : 'category'][(string) $row['id']] = (int) $row['n'];
        }

        return [$counts['group'], $counts['category']];
    }

    /**
     * @return array<string, string> winner's team name by cup category id
     */
    private function cupWinners(string $season): array
    {
        $winners = [];
        $rows = $this->connection->fetchAllAssociative(
            self::CUP_FINALS,
            ['season' => $season, 'finished' => self::FINISHED],
            ['finished' => ArrayParameterType::STRING],
        );

        foreach ($rows as $row) {
            if ($row['home_games'] === $row['away_games']) {
                continue;
            }

            $winners[(string) $row['category_id']] = (string) (
                (int) $row['home_games'] > (int) $row['away_games'] ? $row['home'] : $row['away']
            );
        }

        return $winners;
    }
}
