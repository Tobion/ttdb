<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * Wins, sets and balls of an entry over some games (a group, the regular rounds, the games among tied
 * players).
 */
final readonly class RankingRecord
{
    public function __construct(
        public int $wins = 0,
        public int $losses = 0,
        public int $setsWon = 0,
        public int $setsLost = 0,
        public int $ballsWon = 0,
        public int $ballsLost = 0,
    ) {}

    /**
     * @param list<GroupGame> $games
     */
    public static function of(string $entry, array $games): self
    {
        $record = new self();

        foreach ($games as $game) {
            if (!$game->involves($entry)) {
                continue;
            }

            $record = $record->with($game, $entry);
        }

        return $record;
    }

    public function setDifference(): int
    {
        return $this->setsWon - $this->setsLost;
    }

    public function ballDifference(): int
    {
        return $this->ballsWon - $this->ballsLost;
    }

    public function plus(self $other): self
    {
        return new self(
            $this->wins + $other->wins,
            $this->losses + $other->losses,
            $this->setsWon + $other->setsWon,
            $this->setsLost + $other->setsLost,
            $this->ballsWon + $other->ballsWon,
            $this->ballsLost + $other->ballsLost,
        );
    }

    /**
     * Compares the set ratio, then the ball ratio (higher first; a ratio without losses is the best).
     */
    public static function compareRatios(self $a, self $b): int
    {
        $bySets = self::compareRatio($b->setsWon, $b->setsLost, $a->setsWon, $a->setsLost);

        return 0 !== $bySets ? $bySets : self::compareRatio($b->ballsWon, $b->ballsLost, $a->ballsWon, $a->ballsLost);
    }

    private function with(GroupGame $game, string $entry): self
    {
        $home = $game->home === $entry;
        $won = $game->winner() === $entry;
        $lost = null !== $game->winner() && !$won;

        return new self(
            $this->wins + ($won ? 1 : 0),
            $this->losses + ($lost ? 1 : 0),
            $this->setsWon + ($home ? $game->homeSets : $game->awaySets),
            $this->setsLost + ($home ? $game->awaySets : $game->homeSets),
            $this->ballsWon + ($home ? $game->homeBalls : $game->awayBalls),
            $this->ballsLost + ($home ? $game->awayBalls : $game->homeBalls),
        );
    }

    /**
     * Compares wonA/lostA with wonB/lostB without floats (x/0 is better than any finite ratio).
     */
    private static function compareRatio(int $wonA, int $lostA, int $wonB, int $lostB): int
    {
        if (0 === $lostA || 0 === $lostB) {
            return [0 === $lostA, $wonA] <=> [0 === $lostB, $wonB];
        }

        return ($wonA * $lostB) <=> ($wonB * $lostA);
    }
}
