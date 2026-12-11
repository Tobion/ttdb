<?php

declare(strict_types=1);

namespace App\Query;

/**
 * A player as shown in the career stats: id for the link, name as "Last, First".
 */
final readonly class CareerPerson
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
