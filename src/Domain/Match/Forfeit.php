<?php

declare(strict_types=1);

namespace App\Domain\Match;

/**
 * Which team lost a match by forfeit (WR 31/33). Both teams can be at fault (e.g. neither appeared).
 */
enum Forfeit: string
{
    case Home = 'home';
    case Away = 'away';
    case Both = 'both';

    /**
     * The team that gets the games: the opponent of the team at fault; nobody if both are.
     */
    public function winner(): ?Side
    {
        return match ($this) {
            self::Home => Side::Away,
            self::Away => Side::Home,
            self::Both => null,
        };
    }
}
