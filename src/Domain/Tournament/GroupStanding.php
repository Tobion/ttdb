<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * An entry's line of a group table (or of the final).
 */
final readonly class GroupStanding
{
    public function __construct(
        public string $entry,
        public RankingRecord $record,
        /** Null: the entry's games are annulled (status other than "played"). */
        public ?int $rank,
        public int $points,
        /** Level after all tie-breaks: the TK decides by lot. */
        public bool $tied = false,
    ) {}
}
