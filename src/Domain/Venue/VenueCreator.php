<?php

declare(strict_types=1);

namespace App\Domain\Venue;

use App\Entity\Club;
use App\Entity\Venue;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates venues of a club.
 * The caller flushes.
 */
final readonly class VenueCreator
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    public function create(Club $club, string $name, Weekday $weekday, \DateTimeImmutable $defaultStartTime): Venue
    {
        $venue = new Venue($club, $name, $weekday, $defaultStartTime);
        $this->entityManager->persist($venue);

        return $venue;
    }
}
