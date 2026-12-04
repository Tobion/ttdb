<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Club;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Club>
 */
final class ClubRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Club::class);
    }

    public function findOneBySlug(string $slug): ?Club
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    public function isSlugTaken(string $slug): bool
    {
        return null !== $this->findOneBy(['slug' => $slug]);
    }
}
