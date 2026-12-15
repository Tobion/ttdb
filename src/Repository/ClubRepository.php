<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Club;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Club>
 */
final class ClubRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Club::class);
    }

    /**
     * All clubs with their regions, by region name and club name.
     *
     * @return list<Club>
     */
    public function findAllWithRegion(): array
    {
        $query = $this
            ->createQueryBuilder('c')
            ->addSelect('r')
            ->join('c.region', 'r')
            ->orderBy('r.name', SortDirection::Ascending)
            ->addOrderBy('c.name', SortDirection::Ascending)
            ->getQuery();

        return self::resultsOf($query->getResult(), Club::class);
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
