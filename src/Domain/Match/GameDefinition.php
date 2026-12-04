<?php

declare(strict_types=1);

namespace App\Domain\Match;

/**
 * One game of a match format, e.g. game 4 of the league format: single "B-X" between home position B
 * and away position X. For doubles without positions the players are chosen freely (league, SPEC §2.2).
 */
final readonly class GameDefinition
{
    /**
     * @param list<string> $homePositions lineup positions playing for the home team (empty: free choice)
     * @param list<string> $awayPositions
     */
    public function __construct(
        public int $number,
        public GameType $type,
        public string $label,
        public array $homePositions,
        public array $awayPositions,
    ) {}

    public function hasFreePlayerChoice(): bool
    {
        return [] === $this->homePositions;
    }
}
