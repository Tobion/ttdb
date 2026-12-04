<?php

declare(strict_types=1);

namespace App\Domain\Venue;

use App\Domain\Slug\SlugGenerator;
use App\Entity\Club;
use App\Entity\Venue;
use App\Repository\VenueRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates venues with a slug that is unique within the club (anchor "#venue-{slug}" on the club page).
 * The caller flushes.
 */
final readonly class VenueCreator
{
    public function __construct(
        private VenueRepository $venues,
        private SlugGenerator $slugGenerator,
        private EntityManagerInterface $entityManager,
    ) {}

    public function create(Club $club, string $name, Weekday $weekday, \DateTimeImmutable $defaultStartTime): Venue
    {
        $slug = $this->slugGenerator->uniqueSlug($name, fn(string $slug): bool => $this->venues->isSlugTaken(
            $club,
            $slug,
        ));
        $venue = new Venue($club, $name, $slug, $weekday, $defaultStartTime);
        $this->entityManager->persist($venue);

        return $venue;
    }
}
