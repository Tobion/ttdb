<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * What an import of a legacy season did: counts per kind of record and notes on records that were skipped,
 * changed or inferred.
 */
final class ImportReport
{
    /** @var array<string, int> */
    public private(set) array $counts = [];

    /** @var list<string> */
    public private(set) array $notes = [];

    public function count(string $kind, int $by = 1): void
    {
        $this->counts[$kind] = ($this->counts[$kind] ?? 0) + $by;
    }

    public function note(string $note): void
    {
        $this->notes[] = $note;
    }
}
