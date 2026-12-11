<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * Everything the replay needs of one season.
 */
final readonly class ReplaySeason
{
    /**
     * @param list<ReplayGame> $games
     * @param list<ReplayClassification> $classifications
     */
    public function __construct(
        public string $id,
        public \DateTimeImmutable $startsOn,
        public \DateTimeImmutable $endsOn,
        public EloRangeTable $ranges,
        public array $games,
        public array $classifications,
    ) {}
}
