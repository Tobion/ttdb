<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * A player's rating day as computed by the replay (rounded ratings), see {@see \App\Entity\RatingDay}.
 */
final readonly class RatingDayResult
{
    public function __construct(
        public string $player,
        public string $season,
        public \DateTimeImmutable $day,
        public int $games,
        public int $wins,
        public int $ratingBefore,
        public int $rating,
        public bool $reset,
    ) {}

    public function key(): string
    {
        return $this->player . '|' . $this->day->format('Y-m-d');
    }
}
