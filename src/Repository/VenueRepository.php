<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Venue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Venue>
 */
final class VenueRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Venue::class);
    }

    /**
     * The active venues by name, with their club (shown in choice labels) in the same query.
     *
     * @return list<Venue>
     */
    public function findActiveWithClub(): array
    {
        return self::resultsOf(
            $this
                ->createQueryBuilder('v')
                ->addSelect('c')
                ->join('v.club', 'c')
                ->andWhere('v.active = true')
                ->orderBy('v.name', 'ASC')
                ->getQuery()
                ->getResult(),
            Venue::class,
        );
    }
}
