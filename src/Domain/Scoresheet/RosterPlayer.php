<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * A registered player Claude may choose for a lineup position.
 */
final readonly class RosterPlayer
{
    public function __construct(
        public string $id,
        public string $name,
        public ?int $licenceNumber = null,
        public ?int $classification = null,
    ) {}
}
