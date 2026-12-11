<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\EloRange;
use App\Entity\Season;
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
     * @return list<EloRange> the season's own table, by classification
     */
    public function findOfSeason(Season $season): array
    {
        return array_values($this->findBy(['season' => $season], ['classification' => 'ASC']));
    }
}
