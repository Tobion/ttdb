<?php

declare(strict_types=1);

namespace App\Domain\Club;

use App\Domain\Slug\SlugGenerator;
use App\Domain\Team\TeamCreator;
use App\Entity\Club;
use App\Repository\ClubRepository;
use App\Repository\TeamRepository;

/**
 * Gives a club the slug of its current short name if its slug comes from an earlier one, and its teams of
 * all seasons follow ("{club slug}-{number}"). Old links stop working: for the legacy import, whose oldest
 * season created the clubs under the names of back then (PLAN M16) – a club renamed in the app keeps its
 * slug. The caller flushes.
 */
final readonly class ClubSlugUpdate
{
    public function __construct(
        private ClubRepository $clubs,
        private TeamRepository $teams,
        private SlugGenerator $slugGenerator,
    ) {}

    /**
     * @return ?string the old slug if it was changed
     */
    public function follow(Club $club): ?string
    {
        $base = $this->slugGenerator->slugify($club->shortName);

        // Its own name already ("swiss-life", or "swiss-life-2" where "swiss-life" was taken).
        if (
            $club->slug === $base
            || 1 === preg_match('/^' . preg_quote($base, delimiter: '/') . '-\d+$/', $club->slug)
        ) {
            return null;
        }

        $old = $club->slug;
        $club->changeSlug($this->slugGenerator->uniqueSlug($club->shortName, $this->clubs->isSlugTaken(...)));

        foreach ($this->teams->findBy(['club' => $club]) as $team) {
            $team->renumber($team->number, TeamCreator::slugFor($club, $team->number, $team->competition->teamPrefix));
        }

        return $old;
    }
}
