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
 * the cup winners, the rising star, the most active player and the best doubles pair. A fixed number of
 * queries, whatever the number of competitions, groups and categories.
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

    /** Per player of the season: Elo change (last rating minus the rating before the first day) and rated singles. */
    private const string RATING_CHANGES = <<<'SQL'
        SELECT rd.player_id, p.first_name, p.last_name, SUM(rd.games) AS games,
            (ARRAY_AGG(rd.rating ORDER BY rd.day DESC))[1] - (ARRAY_AGG(rd.rating_before ORDER BY rd.day))[1] AS change
        FROM rating_day rd
        JOIN player pl ON pl.id = rd.player_id
        JOIN person p ON p.id = pl.person_id
        WHERE rd.season_id = :season
        GROUP BY rd.player_id, p.first_name, p.last_name
        SQL;

    /** All played games of the season (singles and doubles), counted like {@see MOST_GAMES}. */
    private const string GAMES_PLAYED = <<<'SQL'
        SELECT COUNT(*)
        FROM game g
        LEFT JOIN team_match m ON m.id = g.match_id
        LEFT JOIN tournament_group tg ON tg.id = g.tournament_group_id
        LEFT JOIN tournament_round r ON r.id = tg.round_id
        JOIN competition c ON c.id = COALESCE(m.competition_id, r.competition_id)
        WHERE c.season_id = :season AND g.status = 'played'
            AND (m.id IS NULL OR m.status IN ('played', 'forfeit'))
            AND (tg.id IS NULL OR tg.published_at IS NOT NULL)
            AND NOT EXISTS (
                SELECT 1 FROM tournament_group_entry ge
                JOIN tournament_entry e ON e.id = ge.entry_id
                JOIN game_player x ON x.game_id = g.id AND x.player_id = e.player_id
                WHERE ge.group_id = tg.id AND ge.status <> 'played'
            )
        SQL;

    /**
     * The player with the most played games of the season, singles and doubles: no walkovers, nothing "not
     * played", finished team matches and published tournament groups, no annulled tournament games.
     */
    private const string MOST_GAMES = <<<'SQL'
        SELECT gp.player_id, p.first_name, p.last_name, COUNT(DISTINCT g.id) AS games
        FROM game_player gp
        JOIN game g ON g.id = gp.game_id
        LEFT JOIN team_match m ON m.id = g.match_id
        LEFT JOIN tournament_group tg ON tg.id = g.tournament_group_id
        LEFT JOIN tournament_round r ON r.id = tg.round_id
        JOIN competition c ON c.id = COALESCE(m.competition_id, r.competition_id)
        JOIN player pl ON pl.id = gp.player_id
        JOIN person p ON p.id = pl.person_id
        WHERE c.season_id = :season AND g.status = 'played'
            AND (m.id IS NULL OR m.status IN ('played', 'forfeit'))
            AND (tg.id IS NULL OR tg.published_at IS NOT NULL)
            AND NOT EXISTS (
                SELECT 1 FROM tournament_group_entry ge
                JOIN tournament_entry e ON e.id = ge.entry_id
                JOIN game_player x ON x.game_id = g.id AND x.player_id = e.player_id
                WHERE ge.group_id = tg.id AND ge.status <> 'played'
            )
        GROUP BY gp.player_id, p.first_name, p.last_name
        ORDER BY games DESC, p.last_name, p.first_name
        LIMIT 1
        SQL;

    /**
     * The doubles pair with the largest difference of won and lost doubles (only if positive), whatever the
     * order of the two players; on a tie the one with fewer defeats, then by name. Played doubles of finished
     * team matches (tournaments have none); pairs with an unknown player are left out.
     */
    private const string BEST_DOUBLES = <<<'SQL'
        WITH pairs AS (
            SELECT LEAST(a.player_id, b.player_id) AS player1, GREATEST(a.player_id, b.player_id) AS player2,
                COUNT(*) FILTER (WHERE (a.side = 'home') = (g.home_sets > g.away_sets)) AS won,
                COUNT(*) FILTER (WHERE (a.side = 'home') <> (g.home_sets > g.away_sets)) AS lost
            FROM game g
            JOIN team_match m ON m.id = g.match_id
            JOIN competition c ON c.id = m.competition_id
            JOIN game_player a ON a.game_id = g.id AND a.slot = 1
            JOIN game_player b ON b.game_id = g.id AND b.slot = 2 AND b.side = a.side
            WHERE c.season_id = :season AND g.type = 'double' AND g.status = 'played' AND m.status IN (:finished)
                AND a.player_id IS NOT NULL AND b.player_id IS NOT NULL
            GROUP BY 1, 2
        )
        SELECT d.player1, p1.first_name || ' ' || p1.last_name AS name1,
            d.player2, p2.first_name || ' ' || p2.last_name AS name2, d.won, d.lost
        FROM pairs d
        JOIN player pl1 ON pl1.id = d.player1 JOIN person p1 ON p1.id = pl1.person_id
        JOIN player pl2 ON pl2.id = d.player2 JOIN person p2 ON p2.id = pl2.person_id
        WHERE d.won > d.lost
        ORDER BY d.won - d.lost DESC, d.lost, p1.last_name, p1.first_name, p2.last_name, p2.first_name
        LIMIT 1
        SQL;

    public function __construct(
        private Connection $connection,
    ) {}

    public function forSeason(Season $season): SeasonOverview
    {
        $id = $season->id->toRfc4122();
        [$competitions, $players, $clubs] = $this->competitions($id);
        [$perGroup, $perCategory] = $this->perGroupAndCategory($id);

        [$risingStar, $mostActive] = $this->standouts($id);

        return new SeasonOverview(
            $players,
            $clubs,
            $competitions,
            $perGroup,
            $perCategory,
            $this->cupWinners($id),
            $risingStar,
            $mostActive,
            (int) $this->connection->fetchOne(self::GAMES_PLAYED, ['season' => $id]),
            $this->bestDoubles($id),
        );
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

    /**
     * The «Shootingstar» (largest Elo gain of the season; on a tie more singles, then by name) and the
     * «Dauerbrenner» (most played games, singles and doubles).
     *
     * @return array{?SeasonStandout, ?SeasonStandout}
     */
    private function standouts(string $season): array
    {
        $rising = array_map(
            static fn(array $row): SeasonStandout => self::standout($row, (int) $row['change']),
            $this->connection->fetchAllAssociative(self::RATING_CHANGES, ['season' => $season]),
        );
        usort(
            $rising,
            static fn(SeasonStandout $a, SeasonStandout $b): int => (
                [$b->change, $b->games, $a->name] <=> [$a->change, $a->games, $b->name]
            ),
        );
        $active = $this->connection->fetchAssociative(self::MOST_GAMES, ['season' => $season]);

        return [
            null !== ($rising[0] ?? null) && $rising[0]->change > 0 ? $rising[0] : null,
            false === $active ? null : self::standout($active, 0),
        ];
    }

    private function bestDoubles(string $season): ?SeasonBestDoubles
    {
        $row = $this->connection->fetchAssociative(
            self::BEST_DOUBLES,
            ['season' => $season, 'finished' => self::FINISHED],
            ['finished' => ArrayParameterType::STRING],
        );

        return (
            false === $row
                ? null
                : new SeasonBestDoubles(
                    [
                        (string) $row['player1'] => (string) $row['name1'],
                        (string) $row['player2'] => (string) $row['name2'],
                    ],
                    (int) $row['won'],
                    (int) $row['lost'],
                )
        );
    }

    /**
     * @param array<string, mixed> $row player_id, first_name, last_name, games
     */
    private static function standout(array $row, int $change): SeasonStandout
    {
        return new SeasonStandout(
            (string) $row['player_id'],
            (string) $row['first_name'] . ' ' . (string) $row['last_name'],
            $change,
            (int) $row['games'],
        );
    }
}
