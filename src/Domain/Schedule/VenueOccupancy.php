<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Entity\Venue;

/**
 * How many matches a venue has per evening – the other matches (from the database) plus the proposals of
 * the date proposer as it goes.
 */
final class VenueOccupancy
{
    /**
     * @param array<string, int> $counts by "venue id|Y-m-d"
     */
    public function __construct(
        private array $counts = [],
    ) {}

    public static function key(Venue $venue, \DateTimeImmutable $day): string
    {
        return $venue->id->toRfc4122() . '|' . $day->format('Y-m-d');
    }

    public function count(Venue $venue, \DateTimeImmutable $day): int
    {
        return $this->counts[self::key($venue, $day)] ?? 0;
    }

    public function hasRoom(Venue $venue, \DateTimeImmutable $day): bool
    {
        return $this->count($venue, $day) < $venue->maxParallelMatches;
    }

    public function isOverbooked(Venue $venue, \DateTimeImmutable $day): bool
    {
        return $this->count($venue, $day) > $venue->maxParallelMatches;
    }

    public function add(Venue $venue, \DateTimeImmutable $day): void
    {
        $key = self::key($venue, $day);
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
    }
}
