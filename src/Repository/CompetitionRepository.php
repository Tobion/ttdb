<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Competition\CompetitionType;
use App\Entity\Competition;
use App\Entity\Season;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Competition>
 */
final class CompetitionRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Competition::class);
    }

    /**
     * @return list<Competition> league first, then cup, then tournaments; by name within a type
     */
    public function findBySeason(Season $season): array
    {
        $query = $this
            ->createQueryBuilder('c')
            ->addSelect('CASE c.type WHEN :league THEN 0 WHEN :cup THEN 1 ELSE 2 END AS HIDDEN typeOrder')
            ->andWhere('c.season = :season')
            ->setParameter('season', $season)
            ->setParameter('league', CompetitionType::League->value)
            ->setParameter('cup', CompetitionType::Cup->value)
            ->orderBy('typeOrder', 'ASC')
            ->addOrderBy('c.name', 'ASC')
            ->getQuery();

        return self::resultsOf($query->getResult(), Competition::class);
    }

    /**
     * The season's tournaments (player entries instead of teams).
     *
     * @return list<Competition>
     */
    public function findTournamentsBySeason(Season $season): array
    {
        return array_values(array_filter(
            $this->findBySeason($season),
            static fn(Competition $competition): bool => !$competition->type->hasTeams(),
        ));
    }

    /**
     * The season's competitions clubs register teams for (league, cup), league first.
     *
     * @return list<Competition>
     */
    public function findWithTeamsBySeason(Season $season): array
    {
        return array_values(array_filter(
            $this->findBySeason($season),
            static fn(Competition $competition): bool => $competition->type->hasTeams(),
        ));
    }
}
