<?php

declare(strict_types=1);

namespace App\Domain\Player;

use App\Entity\PlayerRegistration;

final class AlreadyRegistered extends \DomainException
{
    public function __construct(
        public readonly PlayerRegistration $existing,
    ) {
        parent::__construct(sprintf(
            '%s is already registered for %s in season %s.',
            $existing->player->person->fullName,
            $existing->club->name,
            $existing->season->name,
        ));
    }
}
