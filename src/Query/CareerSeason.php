<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Season;

/**
 * A season of a player's career (SPEC §2.5), from start to end: the classification played with (at the first
 * game; also the one at the end if it changed), Elo at the start and end, singles that counted, and the
 * classification the final Elo corresponds to (what closing the season would assign) with its Elo range.
 */
final readonly class CareerSeason
{
    public function __construct(
        public Season $season,
        public ?int $classificationStart,
        public ?int $classificationEnd,
        public int $ratingBefore,
        public int $rating,
        public int $games,
        public int $wins,
        public int $eloClassification,
        public ?int $eloMin,
        public ?int $eloMax,
    ) {}

    public function change(): int
    {
        return $this->rating - $this->ratingBefore;
    }

    public function classificationChanged(): bool
    {
        return (
            null !== $this->classificationStart
            && null !== $this->classificationEnd
            && $this->classificationStart !== $this->classificationEnd
        );
    }
}
