<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * A cup match of the old app (MCMatches) by the seeds of its teams and its stored games total.
 */
final readonly class LegacyCupMatch
{
    public function __construct(
        public int $event,
        public int $homeSeed,
        public int $awaySeed,
        public int $homeGames,
        public int $awayGames,
    ) {}

    public function isPlayed(): bool
    {
        return ($this->homeGames + $this->awayGames) > 0;
    }
}
