<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Club;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Entity\Team;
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
     * The clubs of the season's region taking part in it (registered players or teams, as for the seasons of a club:
     * {@see SeasonRepository::findForClub()}), by name.
     *
     * @return list<Club>
     */
    public function findActiveIn(Season $season): array
    {
        $query = $this
            ->createQueryBuilder('c')
            ->andWhere('c.region = :region')
            ->andWhere(
                'EXISTS (SELECT 1 FROM '
                . PlayerRegistration::class
                . ' r WHERE r.season = :season AND r.club = c)'
                . ' OR EXISTS (SELECT 1 FROM '
                . Team::class
                . ' t JOIN t.competition co WHERE co.season = :season AND t.club = c)',
            )
            ->setParameter('region', $season->region)
            ->setParameter('season', $season)
            ->orderBy('c.name', SortDirection::Ascending)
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
