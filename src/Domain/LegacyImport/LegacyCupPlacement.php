<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Match\Side;

/**
 * Where a legacy cup match belongs in the seeded bracket, and how it ended (see {@see LegacyCupBracket}).
 */
final readonly class LegacyCupPlacement
{
    public function __construct(
        public int $round,
        public int $slot,
        /** Null: not played (a pairing the old app filled in ahead, or a match that never took place). */
        public ?Side $winner,
        public bool $walkover,
    ) {}
}
