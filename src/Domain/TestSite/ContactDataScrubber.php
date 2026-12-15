<?php

declare(strict_types=1);

namespace App\Domain\TestSite;

use Doctrine\DBAL\Connection;

/**
 * Removes the persons' private contact data – emails, phone numbers, addresses – from a copy of production's
 * database for the public test instance (docs/operations.md, "Test instance"), and empties the audit log, whose
 * recorded changes contain such data too. Accounts (login emails) stay as in production.
 */
final readonly class ContactDataScrubber
{
    private const array CONTACT_COLUMNS = [
        'email',
        'phone_mobile',
        'phone_business',
        'phone_private',
        'address_street',
        'address_zip',
        'address_city',
    ];

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @return array{persons: int, auditEntries: int} persons changed, audit entries deleted
     */
    public function scrub(): array
    {
        return $this->connection->transactional(static function (Connection $connection): array {
            $persons = $connection->executeStatement(sprintf(
                'UPDATE person SET %s WHERE %s',
                implode(', ', array_map(
                    static fn(string $column): string => $column . ' = NULL',
                    self::CONTACT_COLUMNS,
                )),
                implode(' OR ', array_map(
                    static fn(string $column): string => $column . ' IS NOT NULL',
                    self::CONTACT_COLUMNS,
                )),
            ));
            $auditEntries = $connection->executeStatement('DELETE FROM audit_log');

            return ['persons' => (int) $persons, 'auditEntries' => (int) $auditEntries];
        });
    }
}
