<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * A game of a tournament group for the ranking: the two entries with their sets and balls.
 */
final readonly class GroupGame
{
    public function __construct(
        public string $home,
        public string $away,
        public int $homeSets,
        public int $awaySets,
        public int $homeBalls = 0,
        public int $awayBalls = 0,
    ) {}

    public function winner(): ?string
    {
        return match (true) {
            $this->homeSets > $this->awaySets => $this->home,
            $this->awaySets > $this->homeSets => $this->away,
            default => null,
        };
    }

    public function involves(string $entry): bool
    {
        return $this->home === $entry || $this->away === $entry;
    }
}
