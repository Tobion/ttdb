<?php

declare(strict_types=1);

namespace App\Query;

final readonly class PlayerSearchHit
{
    public function __construct(
        public string $id,
        public string $name,
        /** Club of the latest registration. */
        public string $club,
        /** Season of the latest registration, e.g. "2027/28". */
        public string $season,
        public bool $current,
    ) {}
}
