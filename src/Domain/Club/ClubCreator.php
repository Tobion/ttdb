<?php

declare(strict_types=1);

namespace App\Domain\Club;

use App\Domain\Slug\SlugGenerator;
use App\Entity\Club;
use App\Entity\Region;
use App\Repository\ClubRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates clubs with a unique, stable URL slug derived from the short name ("Swiss Life" → "swiss-life").
 * The caller flushes.
 */
final readonly class ClubCreator
{
    public function __construct(
        private ClubRepository $clubs,
        private SlugGenerator $slugGenerator,
        private EntityManagerInterface $entityManager,
    ) {}

    public function create(Region $region, string $name, string $shortName): Club
    {
        $slug = $this->slugGenerator->uniqueSlug($shortName, $this->clubs->isSlugTaken(...));
        $club = new Club($region, $name, $shortName, $slug);
        $this->entityManager->persist($club);

        return $club;
    }
}
