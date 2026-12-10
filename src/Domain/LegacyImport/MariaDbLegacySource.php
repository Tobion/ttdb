<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

/**
 * Reads a legacy season from the old app's database, loaded unchanged into MariaDB (`make legacy-load`).
 */
final readonly class MariaDbLegacySource implements LegacySource
{
    private Connection $connection;

    /**
     * @param string $url server URL, e.g. mysql://root:legacy@legacy-database:3306 (LEGACY_DATABASE_URL)
     * @param string $database e.g. legacy_2526
     */
    public function __construct(string $url, string $database)
    {
        $params = new DsnParser(['mysql' => 'pdo_mysql'])->parse($url);
        $this->connection = DriverManager::getConnection([
            ...$params,
            'dbname' => $database,
            'charset' => 'utf8mb4',
        ]);
    }

    /**
     * The table's rows in import order. The schema grew over the years (2006/07 has no cup and tournament
     * tables, some columns are missing): a missing table has no rows, a missing sort column falls back to the
     * table's first column (its key); missing columns read as 0 or '' (LegacyRow).
     */
    public function rows(LegacyTable $table): array
    {
        $columns = $this->columns($table);

        if ([] === $columns) {
            return [];
        }

        $orderBy = in_array($table->orderBy(), $columns, strict: true) ? $table->orderBy() : $columns[0];
        $rows = $this->connection->fetchAllAssociative(sprintf(
            'SELECT * FROM `%s` ORDER BY `%s`',
            $table->value,
            $orderBy,
        ));

        return array_map(
            static fn(array $row): LegacyRow => new LegacyRow(array_map(
                static fn(mixed $value): string|int|float|bool|null => is_scalar($value) ? $value : null,
                $row,
            )),
            $rows,
        );
    }

    /**
     * @return list<string> the table's columns in order, empty if the table does not exist
     */
    private function columns(LegacyTable $table): array
    {
        $columns = $this->connection->fetchFirstColumn('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?'
        . ' ORDER BY ordinal_position', [$table->value]);

        return array_values(array_map(static fn(mixed $column): string => is_string($column) ? $column : '', $columns));
    }
}
