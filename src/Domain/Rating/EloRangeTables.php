<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use App\Entity\Season;
use Doctrine\DBAL\Connection;

/**
 * Which Elo range table applies to a season (SPEC §2.5): the season's own, otherwise the newest earlier
 * season's, otherwise the built-in STT table of 2026/27.
 */
final readonly class EloRangeTables
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function forSeason(Season $season): EloRangeTable
    {
        return $this->all()[$season->id->toRfc4122()] ?? EloRangeTable::stt();
    }

    /**
     * Whether the season has its own table (otherwise it inherits one).
     */
    public function hasOwn(Season $season): bool
    {
        return false !== $this->connection->fetchOne('SELECT 1 FROM elo_range WHERE season_id = ? LIMIT 1', [$season->id->toRfc4122()]);
    }

    /**
     * @return array<string, EloRangeTable> season id => table in effect, for every season
     */
    public function all(): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT s.id AS season, r.classification, r.min_elo, r.starting_elo
            FROM season s LEFT JOIN elo_range r ON r.season_id = s.id
            ORDER BY s.starts_on, r.classification');
        /** @var array<string, array<int, array{?int, int}>> $own */
        $own = [];

        foreach ($rows as $row) {
            $season = (string) $row['season'];
            $own[$season] ??= [];

            if (null !== $row['classification']) {
                $own[$season][(int) $row['classification']] = [
                    null === $row['min_elo'] ? null : (int) $row['min_elo'],
                    (int) $row['starting_elo'],
                ];
            }
        }

        $tables = [];
        $current = EloRangeTable::stt();

        foreach ($own as $season => $ranges) {
            if ([] !== $ranges) {
                $current = new EloRangeTable($ranges);
            }

            $tables[$season] = $current;
        }

        return $tables;
    }
}
