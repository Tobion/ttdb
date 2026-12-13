<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * A season as the replay needs it: its days, its Elo range table and its games (days within the season).
 */
final readonly class ReplaySeason
{
    /**
     * @param list<ReplayGame> $games
     */
    public function __construct(
        public string $id,
        public \DateTimeImmutable $startsOn,
        public \DateTimeImmutable $endsOn,
        public EloRangeTable $ranges,
        public array $games,
    ) {}

    public function contains(\DateTimeImmutable $day): bool
    {
        return $this->startsOn <= $day && $day <= $this->endsOn;
    }
}
