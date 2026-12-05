<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Player;

final readonly class PlayerUsageRow
{
    public function __construct(
        public Player $player,
        /** Stammspieler of the team (otherwise Ersatzspieler) */
        public bool $regular,
        /** team matches played for the team */
        public int $matches,
        public int $singlesWon,
        public int $singlesLost,
        /** in effect today (for a past season: at its end) */
        public ?int $classification = null,
    ) {}
}
