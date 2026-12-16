<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Competition\CompetitionType;
use App\Entity\Competition;
use App\Entity\Season;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UuidType;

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
            ->orderBy('typeOrder', SortDirection::Ascending)
            ->addOrderBy('c.name', SortDirection::Ascending)
            ->getQuery();

        return self::resultsOf($query->getResult(), Competition::class);
    }

    /**
     * Like {@see findBySeason()}, with the categories and their groups loaded in the same query (overview pages).
     *
     * @return list<Competition>
     */
    public function findBySeasonWithCategories(Season $season): array
    {
        $query = $this
            ->createQueryBuilder('c')
            ->leftJoin('c.categories', 'cat')
            ->leftJoin('cat.groups', 'g')
            ->addSelect('cat', 'g')
            ->addSelect('CASE c.type WHEN :league THEN 0 WHEN :cup THEN 1 ELSE 2 END AS HIDDEN typeOrder')
            ->andWhere('c.season = :season')
            ->setParameter('season', $season)
            ->setParameter('league', CompetitionType::League->value)
            ->setParameter('cup', CompetitionType::Cup->value)
            // The collections' own order (sort, name) applies only when they are loaded on their own.
            ->orderBy('typeOrder', SortDirection::Ascending)
            ->addOrderBy('c.name', SortDirection::Ascending)
            ->addOrderBy('cat.sort', SortDirection::Ascending)
            ->addOrderBy('cat.name', SortDirection::Ascending)
            ->addOrderBy('g.name', SortDirection::Ascending)
            ->getQuery();

        return self::resultsOf($query->getResult(), Competition::class);
    }

    /**
     * The competitions of the season the given competition belongs to – by its id, so a not yet loaded
     * competition is loaded by this query too instead of one of its own.
     *
     * @return list<Competition>
     */
    public function findBySeasonOf(Competition $competition): array
    {
        $query = $this
            ->createQueryBuilder('c')
            ->andWhere(sprintf(
                'c.season = (SELECT IDENTITY(other.season) FROM %s other WHERE other.id = :competition)',
                Competition::class,
            ))
            ->setParameter('competition', $competition->id, UuidType::NAME)
            ->getQuery();

        return self::resultsOf($query->getResult(), Competition::class);
    }

    /**
     * The competitions of several seasons in one query (region menus of the navigation), and of the season the given
     * competition belongs to, see {@see findBySeasonOf()}; ordered like {@see findBySeason()}.
     *
     * @param list<Season> $seasons
     *
     * @return list<Competition>
     */
    public function findBySeasons(array $seasons, ?Competition $competition): array
    {
        $query = $this
            ->createQueryBuilder('c')
            ->addSelect('CASE c.type WHEN :league THEN 0 WHEN :cup THEN 1 ELSE 2 END AS HIDDEN typeOrder')
            ->andWhere(sprintf(
                'c.season IN (:seasons)'
                . ' OR c.season = (SELECT IDENTITY(other.season) FROM %s other WHERE other.id = :competition)',
                Competition::class,
            ))
            ->setParameter('seasons', array_map(
                static fn(Season $season): string => $season->id->toRfc4122(),
                $seasons,
            ))
            ->setParameter('competition', $competition?->id, UuidType::NAME)
            ->setParameter('league', CompetitionType::League->value)
            ->setParameter('cup', CompetitionType::Cup->value)
            ->orderBy('typeOrder', SortDirection::Ascending)
            ->addOrderBy('c.name', SortDirection::Ascending)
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
