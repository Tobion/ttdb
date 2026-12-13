<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\EloRange;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EloRange>
 */
final class EloRangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EloRange::class);
    }

    /**
     * @return list<EloRange> the season year's own table, by classification
     */
    public function findOfYear(int $startYear): array
    {
        return array_values($this->findBy(['startYear' => $startYear], ['classification' => 'ASC']));
    }
}
