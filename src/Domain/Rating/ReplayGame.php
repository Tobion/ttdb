<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * A single that counts for the rating (SPEC §2.5): played, both players known, not annulled.
 */
final readonly class ReplayGame
{
    public function __construct(
        public \DateTimeImmutable $day,
        public string $winner,
        public string $loser,
    ) {}
}
