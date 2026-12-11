<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Season;

/**
 * A season of a player's career (SPEC §2.5): Elo at the start and end, singles that counted, the
 * classification at the end of the season and the one the final Elo corresponds to.
 */
final readonly class CareerSeason
{
    public function __construct(
        public Season $season,
        public int $ratingBefore,
        public int $rating,
        public int $games,
        public int $wins,
        public ?int $classification,
        public int $eloClassification,
    ) {}

    public function change(): int
    {
        return $this->rating - $this->ratingBefore;
    }
}
