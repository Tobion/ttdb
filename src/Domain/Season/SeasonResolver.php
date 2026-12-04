<?php

declare(strict_types=1);

namespace App\Domain\Season;

use App\Entity\Season;
use App\Repository\SeasonRepository;

/**
 * Resolves the season for season-scoped pages: an explicit slug (route parameter or "?season=")
 * or the current season.
 */
final readonly class SeasonResolver
{
    public function __construct(
        private SeasonRepository $seasons,
    ) {}

    /**
     * @throws NoCurrentSeason
     */
    public function current(): Season
    {
        return $this->seasons->findCurrent() ?? throw new NoCurrentSeason();
    }

    /**
     * @return Season|null null if a slug is given but no such season exists
     *
     * @throws NoCurrentSeason if no slug is given and there is no current season
     */
    public function resolve(?string $slug): ?Season
    {
        if (null === $slug || '' === $slug) {
            return $this->current();
        }

        return $this->seasons->findOneBySlug($slug);
    }
}
