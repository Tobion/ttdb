<?php

declare(strict_types=1);

namespace App\Domain\Team;

use App\Entity\Player;
use App\Entity\Team;

final class PlayerInOtherTeam extends \DomainException
{
    public function __construct(
        public readonly Player $player,
        public readonly Team $otherTeam,
    ) {
        parent::__construct(sprintf('%s is already registered for %s.', $player->person->fullName, $otherTeam->name));
    }
}
