<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

/**
 * The pairings of a group's first half (Vorrunde); the second half (Rückrunde) has the same rounds in the
 * same order with home and away swapped.
 */
final readonly class RoundRobinPlan
{
    /**
     * @param list<list<array{string, string}>> $rounds [home id, away id] per match, by round
     * @param list<?string> $byes the team without a match ("spielfrei") per round (odd team counts)
     * @param list<array{int, int}> $unmetSeedPairs decisive pairs (seeds 1–2, 3–4, …) not in the last round
     */
    public function __construct(
        public array $rounds,
        public array $byes,
        public array $unmetSeedPairs,
    ) {}

    /**
     * @return list<list<array{string, string}>> both halves: the first half, then the same rounds swapped
     */
    public function bothHalves(): array
    {
        return [
            ...$this->rounds,
            ...array_map(static fn(array $round): array => array_map(static fn(array $match): array => [
                $match[1],
                $match[0],
            ], $round), $this->rounds),
        ];
    }
}
