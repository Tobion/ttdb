<?php

declare(strict_types=1);

namespace App\Domain\Team;

use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Team;
use App\Repository\TeamRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates and renumbers the teams of a club in a competition. The club chooses the number (usually the
 * strongest team first); it must be free. The slug follows the number: "{club slug}-{number}" (e.g.
 * "swiss-life-2"), unique per competition because club slugs are unique. The caller flushes – before
 * the next create/renumber of the same club, as the check for free numbers reads the database.
 */
final readonly class TeamCreator
{
    public function __construct(
        private TeamRepository $teams,
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * Proposal for a new team: the number after the club's highest team number.
     */
    public function nextNumber(Competition $competition, Club $club): int
    {
        return $this->teams->highestNumber($competition, $club) + 1;
    }

    /**
     * @throws TeamNumberTaken
     */
    public function create(Competition $competition, Club $club, int $number): Team
    {
        $this->ensureFree($competition, $club, $number, null);
        $team = new Team($competition, $club, $number, self::slugFor($club, $number, $competition->teamPrefix));
        $this->entityManager->persist($team);

        return $team;
    }

    /**
     * @throws TeamNumberTaken
     */
    public function renumber(Team $team, int $number): void
    {
        if ($team->number === $number) {
            return;
        }

        $this->ensureFree($team->competition, $team->club, $number, $team);
        $team->renumber($number, self::slugFor($team->club, $number, $team->competition->teamPrefix));
    }

    private function ensureFree(Competition $competition, Club $club, int $number, ?Team $except): void
    {
        $existing = $this->teams->findOneBy(['competition' => $competition, 'club' => $club, 'number' => $number]);

        if (null !== $existing && (null === $except || !$existing->id->equals($except->id))) {
            throw new TeamNumberTaken($existing);
        }
    }

    /**
     * "{club slug}-{number}", e.g. "swiss-life-2"; with the competition's team prefix "ruag-thun-s1".
     */
    public static function slugFor(Club $club, int $number, ?string $prefix = null): string
    {
        return $club->slug . '-' . strtolower((string) $prefix) . $number;
    }
}
