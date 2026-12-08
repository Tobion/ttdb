<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * The data of one legacy season (one database of the old app).
 */
interface LegacySource
{
    /**
     * @return list<LegacyRow> in the table's import order
     */
    public function rows(LegacyTable $table): array;
}
