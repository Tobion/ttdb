<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * An entry's line of a category's ranking over the regular rounds.
 */
final readonly class CumulativeStanding
{
    /**
     * @param array<int, ?int> $roundPoints points per round number (null: did not play / annulled)
     */
    public function __construct(
        public string $entry,
        public int $rank,
        public int $points,
        public array $roundPoints,
        public RankingRecord $record,
        /** Among the best 6 – not when level with players beyond the line (lot). */
        public bool $qualified,
        /** Level after all tie-breaks: the TK decides by lot (matters at the qualification line). */
        public bool $tied,
    ) {}
}
