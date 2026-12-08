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

    public function rows(LegacyTable $table): array
    {
        $rows = $this->connection->fetchAllAssociative(sprintf(
            'SELECT * FROM `%s` ORDER BY `%s`',
            $table->value,
            $table->orderBy(),
        ));

        return array_map(
            static fn(array $row): LegacyRow => new LegacyRow(array_map(
                static fn(mixed $value): string|int|float|bool|null => is_scalar($value) ? $value : null,
                $row,
            )),
            $rows,
        );
    }
}
