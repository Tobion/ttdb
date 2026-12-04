<?php

declare(strict_types=1);

namespace App\Domain\Match;

/**
 * Ball points of one set, validated by the ITTF rules: the winner reaches 11 points with a lead of at
 * least 2; from 10:10 on (deuce) the set continues until one side leads by exactly 2 (12:10, 13:11, …).
 */
final readonly class SetScore
{
    public const int POINTS_TO_WIN = 11;

    public Side $winner;

    /**
     * @throws InvalidScore
     */
    public function __construct(
        public int $home,
        public int $away,
    ) {
        if ($home < 0 || $away < 0) {
            throw new InvalidScore('score.set.negative');
        }

        $winnerPoints = max($home, $away);
        $loserPoints = min($home, $away);
        $valid =
            $winnerPoints === self::POINTS_TO_WIN && $loserPoints <= (self::POINTS_TO_WIN - 2)
            || $winnerPoints > self::POINTS_TO_WIN && ($winnerPoints - $loserPoints) === 2;

        if (!$valid) {
            throw new InvalidScore('score.set.invalid', ['%score%' => $home . ':' . $away]);
        }

        $this->winner = $home > $away ? Side::Home : Side::Away;
    }

    /**
     * The set won by the given side with the loser's points (11:5 for 5, 12:10 for 10).
     */
    public static function wonBy(Side $winner, int $loserPoints): self
    {
        $winnerPoints = max(self::POINTS_TO_WIN, $loserPoints + 2);

        return Side::Home === $winner ? new self($winnerPoints, $loserPoints) : new self($loserPoints, $winnerPoints);
    }

    public function points(Side $side): int
    {
        return Side::Home === $side ? $this->home : $this->away;
    }

    public function __toString(): string
    {
        return $this->home . ':' . $this->away;
    }
}
