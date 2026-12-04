<?php

declare(strict_types=1);

namespace App\Domain\Team;

use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Team;
use App\Repository\TeamRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates the next team of a club in a competition: number = highest number + 1, slug
 * "{club slug}-{number}" (e.g. "swiss-life-2"), unique per competition because club slugs are unique.
 * The caller flushes – before creating another team of the same club, as the number is read from the
 * database.
 */
final readonly class TeamCreator
{
    public function __construct(
        private TeamRepository $teams,
        private EntityManagerInterface $entityManager,
    ) {}

    public function create(Competition $competition, Club $club): Team
    {
        $number = $this->teams->highestNumber($competition, $club) + 1;
        $team = new Team($competition, $club, $number, $club->slug . '-' . $number);
        $this->entityManager->persist($team);

        return $team;
    }
}
