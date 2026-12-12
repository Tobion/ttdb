<?php

declare(strict_types=1);

namespace App\Query;

/**
 * The classification a rating maps to by the Elo ranges, with that range (null where open-ended).
 */
final readonly class EloClass
{
    public function __construct(
        public int $classification,
        public ?int $min,
        public ?int $max,
    ) {}
}
