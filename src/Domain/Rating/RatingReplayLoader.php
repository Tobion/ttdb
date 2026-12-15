<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Loads what the replay needs (SPEC §2.5, §2.9): the latest freeze with its ratings, the open seasons of all regions
 * (locked), their singles after the freeze and the classification history.
 */
final readonly class RatingReplayLoader
{
    public function __construct(
        private Connection $connection,
        private EloRangeTables $rangeTables,
    ) {}

    /**
     * The latest freeze: the replay starts after its day.
     *
     * @return ?array{id: string, freeze: ReplayFreeze}
     */
    public function latestFreeze(): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, frozen_on, frozen_at FROM rating_freeze ORDER BY frozen_on DESC LIMIT 1',
        );

        return (
            false === $row
                ? null
                : [
                    'id' => (string) $row['id'],
                    'freeze' => new ReplayFreeze(
                        new \DateTimeImmutable((string) $row['frozen_on']),
                        new \DateTimeImmutable((string) $row['frozen_at']),
                    ),
                ]
        );
    }

    /**
     * The open seasons of all regions (with days after the freeze), oldest first, locked (SELECT … FOR UPDATE)
     * until the end of the transaction so concurrent recalculations run one after the other.
     *
     * @return array<string, array{starts_on: string, ends_on: string}> by id
     */
    public function lockOpenSeasons(?ReplayFreeze $after): array
    {
        $seasons = [];

        foreach ($this->connection->fetchAllAssociative('SELECT id, starts_on, ends_on FROM season WHERE ends_on > ? ORDER BY starts_on, id FOR UPDATE', [
            null === $after ? '0001-01-01' : $after->frozenOn->format('Y-m-d'),
        ]) as $row) {
            $seasons[(string) $row['id']] = [
                'starts_on' => (string) $row['starts_on'],
                'ends_on' => (string) $row['ends_on'],
            ];
        }

        return $seasons;
    }

    /**
     * @return array<string, int> player id => rating frozen by the freeze
     */
    public function startingRatings(?string $freeze): array
    {
        if (null === $freeze) {
            return [];
        }

        $ratings = [];

        foreach ($this->connection->fetchAllAssociative('SELECT player_id, rating FROM starting_rating WHERE freeze_id = ?', [
            $freeze,
        ]) as $row) {
            $ratings[(string) $row['player_id']] = (int) $row['rating'];
        }

        return $ratings;
    }

    /**
     * The seasons with their games after the freeze (each game's day within its season).
     *
     * @param array<string, array{starts_on: string, ends_on: string}> $seasons
     *
     * @return list<ReplaySeason>
     */
    public function replaySeasons(array $seasons, ?ReplayFreeze $after): array
    {
        if ([] === $seasons) {
            return [];
        }

        $ids = array_keys($seasons);
        $games = $this->games($ids);
        $tables = $this->rangeTables->all();
        $result = [];

        foreach ($seasons as $id => $season) {
            $startsOn = new \DateTimeImmutable($season['starts_on']);
            $endsOn = new \DateTimeImmutable($season['ends_on']);
            $ofSeason = array_map(
                static fn(array $game): ReplayGame => new ReplayGame(
                    min(max($game['day'], $startsOn), $endsOn),
                    $game['winner'],
                    $game['loser'],
                ),
                $games[$id] ?? [],
            );
            $ofSeason = array_values(array_filter(
                $ofSeason,
                static fn(ReplayGame $game): bool => null === $after || $game->day > $after->frozenOn,
            ));
            usort($ofSeason, static fn(ReplayGame $a, ReplayGame $b): int => $a->day <=> $b->day);
            $result[] = new ReplaySeason($id, $startsOn, $endsOn, $tables[$id] ?? EloRangeTable::stt(), $ofSeason);
        }

        return $result;
    }

    /**
     * The singles that count (SPEC §2.5): played (no walkovers, not "not played"), both players known; league
     * and cup games of finished matches, tournament games of published groups unless annulled for a player.
     *
     * @param list<string> $seasons
     *
     * @return array<string, list<array{day: \DateTimeImmutable, winner: string, loser: string}>> by season id
     */
    private function games(array $seasons): array
    {
        $sql = <<<'SQL'
            SELECT c.season_id, m.scheduled_at AS at, s.starts_on, g.home_sets, g.away_sets,
                   hp.player_id AS home, ap.player_id AS away
            FROM game g
            JOIN team_match m ON m.id = g.match_id
            JOIN competition c ON c.id = m.competition_id
            JOIN season s ON s.id = c.season_id
            JOIN game_player hp ON hp.game_id = g.id AND hp.side = 'home'
            JOIN game_player ap ON ap.game_id = g.id AND ap.side = 'away'
            WHERE c.season_id IN (:seasons) AND g.type = 'single' AND g.status = 'played'
              AND m.status IN ('played', 'forfeit')
              AND hp.player_id IS NOT NULL AND ap.player_id IS NOT NULL
            UNION ALL
            SELECT c.season_id, tg.scheduled_at AS at, s.starts_on, g.home_sets, g.away_sets,
                   hp.player_id AS home, ap.player_id AS away
            FROM game g
            JOIN tournament_group tg ON tg.id = g.tournament_group_id
            JOIN tournament_round r ON r.id = tg.round_id
            JOIN competition c ON c.id = r.competition_id
            JOIN season s ON s.id = c.season_id
            JOIN game_player hp ON hp.game_id = g.id AND hp.side = 'home'
            JOIN game_player ap ON ap.game_id = g.id AND ap.side = 'away'
            WHERE c.season_id IN (:seasons) AND g.type = 'single' AND g.status = 'played'
              AND tg.published_at IS NOT NULL
              AND hp.player_id IS NOT NULL AND ap.player_id IS NOT NULL
              AND NOT EXISTS (
                  SELECT 1 FROM tournament_group_entry ge
                  JOIN tournament_entry e ON e.id = ge.entry_id
                  WHERE ge.group_id = tg.id AND ge.status <> 'played' AND e.player_id IN (hp.player_id, ap.player_id)
              )
            SQL;
        $timezone = new \DateTimeZone(date_default_timezone_get());
        $result = [];

        foreach ($this->connection->fetchAllAssociative(
            $sql,
            ['seasons' => $seasons],
            ['seasons' => ArrayParameterType::STRING],
        ) as $row) {
            $homeWon = (int) $row['home_sets'] > (int) $row['away_sets'];

            if ((int) $row['home_sets'] === (int) $row['away_sets']) {
                continue;
            }

            $day = null === $row['at']
                ? new \DateTimeImmutable((string) $row['starts_on'])
                : new \DateTimeImmutable((string) $row['at'])
                    ->setTimezone($timezone)
                    ->setTime(hour: 0, minute: 0);
            $result[(string) $row['season_id']][] = [
                'day' => new \DateTimeImmutable($day->format('Y-m-d')),
                'winner' => (string) ($homeWon ? $row['home'] : $row['away']),
                'loser' => (string) ($homeWon ? $row['away'] : $row['home']),
            ];
        }

        return $result;
    }

    /**
     * The classification history (global, SPEC §2.9).
     *
     * @return list<ReplayClassification>
     */
    public function classifications(): array
    {
        $result = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT id, player_id, value, valid_from, set_at, resets_rating FROM classification',
        ) as $row) {
            $result[] = new ReplayClassification(
                (string) $row['id'],
                (string) $row['player_id'],
                (int) $row['value'],
                new \DateTimeImmutable((string) $row['valid_from']),
                new \DateTimeImmutable((string) $row['set_at']),
                true === $row['resets_rating'],
            );
        }

        return $result;
    }
}
