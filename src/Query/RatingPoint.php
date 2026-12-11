<?php

declare(strict_types=1);

namespace App\Query;

/**
 * A day of a player's rating history (SPEC §2.5).
 */
final readonly class RatingPoint
{
    public function __construct(
        public \DateTimeImmutable $day,
        public string $season,
        public int $ratingBefore,
        public int $rating,
        public int $games,
        public int $wins,
        public bool $reset,
    ) {}
}
