<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use App\Entity\Season;
use Doctrine\DBAL\Connection;

/**
 * Which Elo range table applies to a season (SPEC §2.5): the table of its season year (global for all regions,
 * SPEC §2.9), otherwise the newest earlier year's, otherwise the built-in STT table of 2026/27.
 */
final readonly class EloRangeTables
{
    public function __construct(
        private Connection $connection,
    ) {}

    public function forSeason(Season $season): EloRangeTable
    {
        return $this->forYear($season->startYear);
    }

    /**
     * The table in effect for the seasons starting in the year.
     */
    public function forYear(int $startYear): EloRangeTable
    {
        $table = EloRangeTable::stt();

        foreach ($this->byYear() as $year => $ranges) {
            if ($year > $startYear) {
                break;
            }

            $table = $ranges;
        }

        return $table;
    }

    /**
     * Whether the season's year has its own table (otherwise it inherits one).
     */
    public function hasOwn(Season $season): bool
    {
        return false !== $this->connection->fetchOne('SELECT 1 FROM elo_range WHERE start_year = ? LIMIT 1', [
            $season->startYear,
        ]);
    }

    /**
     * @return array<string, EloRangeTable> season id => table in effect, for every season
     */
    public function all(): array
    {
        $byYear = $this->byYear();
        $tables = [];

        foreach ($this->connection->fetchAllAssociative('SELECT id, name FROM season') as $season) {
            $startYear = (int) substr((string) $season['name'], offset: 0, length: 4);
            $table = EloRangeTable::stt();

            foreach ($byYear as $year => $ranges) {
                if ($year > $startYear) {
                    break;
                }

                $table = $ranges;
            }

            $tables[(string) $season['id']] = $table;
        }

        return $tables;
    }

    /**
     * @return array<int, EloRangeTable> the years with an own table, oldest first
     */
    private function byYear(): array
    {
        /** @var array<int, array<int, array{?int, int}>> $rows */
        $rows = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT start_year, classification, min_elo, starting_elo FROM elo_range ORDER BY start_year, classification',
        ) as $row) {
            $rows[(int) $row['start_year']][(int) $row['classification']] = [
                null === $row['min_elo'] ? null : (int) $row['min_elo'],
                (int) $row['starting_elo'],
            ];
        }

        return array_map(static fn(array $ranges): EloRangeTable => new EloRangeTable($ranges), $rows);
    }
}
