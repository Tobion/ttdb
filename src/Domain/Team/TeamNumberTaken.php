<?php

declare(strict_types=1);

namespace App\Domain\Team;

use App\Entity\Team;

final class TeamNumberTaken extends \DomainException
{
    public function __construct(
        public readonly Team $existing,
    ) {
        parent::__construct(sprintf('%s already exists.', $existing->name));
    }
}
