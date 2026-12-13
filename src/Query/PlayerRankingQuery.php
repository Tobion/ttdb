<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Rating\EloRangeTable;
use App\Domain\Rating\EloRangeTables;
use App\Repository\SeasonRepository;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * The Elo ranking across seasons (SPEC §2.5): every player's latest rating, active players (played in the current
 * or the previous season of any region, SPEC §2.9) ranked; club and classification of the latest season, trend over 12 months, highest
 * rating, singles and last game. One query.
 */
final readonly class PlayerRankingQuery
{
    private const string RANKING = <<<'SQL'
        WITH recent AS (
            SELECT id FROM (
                SELECT s.id, row_number() OVER (PARTITION BY s.region_id ORDER BY s.starts_on DESC) AS n
                FROM season s
                WHERE s.starts_on <= COALESCE(
                    (SELECT c.starts_on FROM season c WHERE c.region_id = s.region_id AND c.is_current),
                    (SELECT MAX(m.starts_on) FROM season m WHERE m.region_id = s.region_id)
                )
            ) per_region
            WHERE n <= 2
        ),
        latest AS (
            SELECT DISTINCT ON (player_id) player_id, rating, day, season_id
            FROM rating_day ORDER BY player_id, day DESC
        ),
        highest AS (
            SELECT DISTINCT ON (player_id) player_id, rating, day
            FROM rating_day ORDER BY player_id, rating DESC, day DESC
        ),
        year_ago AS (
            SELECT DISTINCT ON (player_id) player_id, rating
            FROM rating_day WHERE day <= :yearAgo ORDER BY player_id, day DESC
        ),
        since AS (
            SELECT DISTINCT ON (player_id) player_id, rating_before
            FROM rating_day WHERE day > :yearAgo ORDER BY player_id, day
        ),
        singles AS (
            SELECT player_id, SUM(games) AS games FROM rating_day GROUP BY player_id
        ),
        club AS (
            SELECT DISTINCT ON (r.player_id) r.player_id, c.short_name, c.slug
            FROM player_registration r
            JOIN season s ON s.id = r.season_id
            JOIN club c ON c.id = r.club_id
            ORDER BY r.player_id, s.starts_on DESC
        ),
        classification AS (
            SELECT DISTINCT ON (c.player_id) c.player_id, c.value
            FROM classification c JOIN season s ON s.id = c.season_id
            WHERE c.valid_from <= LEAST(CAST(:today AS DATE), s.ends_on)
            ORDER BY c.player_id, s.starts_on DESC, c.set_at DESC, c.id DESC
        )
        SELECT l.player_id, p.first_name, p.last_name, l.rating, l.day AS last_played,
            l.season_id IN (SELECT id FROM recent) AS active,
            h.rating AS highest, h.day AS highest_on,
            l.rating - COALESCE(y.rating, n.rating_before, l.rating) AS trend,
            g.games AS singles, club.short_name AS club, club.slug AS club_slug, cl.value AS classification
        FROM latest l
        JOIN player pl ON pl.id = l.player_id
        JOIN person p ON p.id = pl.person_id
        JOIN highest h ON h.player_id = l.player_id
        JOIN singles g ON g.player_id = l.player_id
        LEFT JOIN year_ago y ON y.player_id = l.player_id
        LEFT JOIN since n ON n.player_id = l.player_id
        LEFT JOIN club ON club.player_id = l.player_id
        LEFT JOIN classification cl ON cl.player_id = l.player_id
        ORDER BY l.rating DESC, p.last_name, p.first_name
        SQL;

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        private EloRangeTables $rangeTables,
        private SeasonRepository $seasons,
    ) {}

    /**
     * @return list<PlayerRankingRow> by rating; inactive players without a rank
     */
    public function all(): array
    {
        $today = $this->clock->now();
        $current = $this->seasons->findNewestCurrent();
        $ranges = null === $current ? EloRangeTable::stt() : $this->rangeTables->forSeason($current);
        $rank = 0;
        $rows = [];

        foreach ($this->connection->fetchAllAssociative(self::RANKING, [
            'today' => $today->format('Y-m-d'),
            'yearAgo' => $today->modify('-1 year')->format('Y-m-d'),
        ]) as $row) {
            $active = true === $row['active'];
            $eloClassification = $ranges->classificationOf((int) $row['rating']);
            $rows[] = new PlayerRankingRow(
                (string) $row['player_id'],
                (string) $row['last_name'] . ', ' . (string) $row['first_name'],
                $active ? ++$rank : null,
                (int) $row['rating'],
                (int) $row['trend'],
                (int) $row['highest'],
                new \DateTimeImmutable((string) $row['highest_on']),
                (int) $row['singles'],
                new \DateTimeImmutable((string) $row['last_played']),
                null === $row['club'] ? null : (string) $row['club'],
                null === $row['club_slug'] ? null : (string) $row['club_slug'],
                null === $row['classification'] ? null : (int) $row['classification'],
                new EloClass($eloClassification, ...$ranges->range($eloClassification)),
            );
        }

        return $rows;
    }
}
