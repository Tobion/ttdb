<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * A player as the group draw sees it.
 */
final readonly class DrawPlayer
{
    /**
     * @param list<string> $earlierOpponents entry ids met in earlier rounds
     */
    public function __construct(
        public string $entry,
        public string $club,
        /** Classification (round 1) or points so far (later rounds, classification between equal points). */
        public float $strength,
        public array $earlierOpponents = [],
    ) {}
}
