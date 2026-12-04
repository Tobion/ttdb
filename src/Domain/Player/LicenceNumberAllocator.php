<?php

declare(strict_types=1);

namespace App\Domain\Player;

use Doctrine\DBAL\Connection;

/**
 * Hands out new SFFS licence numbers from a PostgreSQL sequence starting at 5000 (all legacy numbers
 * are below 4500, so a later import of legacy seasons cannot collide). Sequences are concurrency-safe;
 * gaps (e.g. after a rollback) are acceptable.
 */
final readonly class LicenceNumberAllocator
{
    public const string SEQUENCE = 'licence_number_seq';

    public function __construct(
        private Connection $connection,
    ) {}

    public function next(): int
    {
        $number = $this->connection->fetchOne(sprintf("SELECT nextval('%s')", self::SEQUENCE));

        if (!is_int($number) && !(is_string($number) && ctype_digit($number))) {
            throw new \UnexpectedValueException('The licence number sequence returned an invalid value.');
        }

        return (int) $number;
    }
}
