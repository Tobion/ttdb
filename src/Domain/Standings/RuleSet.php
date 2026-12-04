<?php

declare(strict_types=1);

namespace App\Domain\Standings;

/**
 * Rules of a league group (SPEC §2.2): match points and ranking order.
 */
enum RuleSet: string
{
    /**
     * Firmensport (WR 14.4, default): points = games won; teams with equal points are ranked by a
     * mini-table of their matches against each other (game, set, ball difference).
     */
    case Firmensport = 'firmensport';

    /**
     * Swiss Table Tennis: 0–2 games → 0 points, 3–4 → 1, 5 → 2, 6–7 → 3, 8–10 → 4; ranking by points,
     * then game, set and ball difference over all matches.
     */
    case Stt = 'stt';

    public function points(int $gamesWon): int
    {
        return match ($this) {
            self::Firmensport => $gamesWon,
            self::Stt => match (true) {
                $gamesWon >= 8 => 4,
                $gamesWon >= 6 => 3,
                5 === $gamesWon => 2,
                $gamesWon >= 3 => 1,
                default => 0,
            },
        };
    }
}
