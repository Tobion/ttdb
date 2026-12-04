<?php

declare(strict_types=1);

namespace App\Domain\Standings;

/**
 * Accumulated results of one team (all matches or, for the Firmensport mini-table, only some).
 */
final class TeamTotals
{
    public private(set) int $played = 0;
    public private(set) int $won = 0;
    public private(set) int $drawn = 0;
    public private(set) int $lost = 0;
    public private(set) int $gamesWon = 0;
    public private(set) int $gamesLost = 0;
    public private(set) int $setsWon = 0;
    public private(set) int $setsLost = 0;
    public private(set) int $ballsWon = 0;
    public private(set) int $ballsLost = 0;
    public private(set) int $points = 0;

    public int $gameDifference {
        get => $this->gamesWon - $this->gamesLost;
    }

    public int $setDifference {
        get => $this->setsWon - $this->setsLost;
    }

    public int $ballDifference {
        get => $this->ballsWon - $this->ballsLost;
    }

    /**
     * @param array{int, int, int} $games won/lost/points
     * @param array{int, int} $sets
     * @param array{int, int} $balls
     */
    public function add(array $games, array $sets, array $balls): void
    {
        [$gamesWon, $gamesLost, $points] = $games;
        ++$this->played;
        $this->won += (int) ($gamesWon > $gamesLost);
        $this->drawn += (int) ($gamesWon === $gamesLost);
        $this->lost += (int) ($gamesWon < $gamesLost);
        $this->gamesWon += $gamesWon;
        $this->gamesLost += $gamesLost;
        $this->setsWon += $sets[0];
        $this->setsLost += $sets[1];
        $this->ballsWon += $balls[0];
        $this->ballsLost += $balls[1];
        $this->points += $points;
    }
}
