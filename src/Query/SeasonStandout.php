<?php

declare(strict_types=1);

namespace App\Query;

/**
 * A player standing out in a season (rising star, most active player) on the season overview.
 */
final readonly class SeasonStandout
{
    public function __construct(
        public string $player,
        public string $name,
        /** Elo change over the season */
        public int $change,
        /** rated singles (Shootingstar) or all played games (Dauerbrenner) */
        public int $games,
    ) {}
}
