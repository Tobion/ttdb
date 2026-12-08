<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\TournamentEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TournamentEntry>
 */
final class TournamentEntryRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TournamentEntry::class);
    }

    /**
     * @return array<string, int> entries per category id (RFC 4122)
     */
    public function countByCategory(Competition $tournament): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<'SQL'
                    SELECT category_id, COUNT(*) AS entries FROM tournament_entry
                    WHERE competition_id = :tournament AND category_id IS NOT NULL
                    GROUP BY category_id
                    SQL,
                ['tournament' => $tournament->id->toRfc4122()],
            );
        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row['category_id']] = (int) $row['entries'];
        }

        return $counts;
    }

    /**
     * Entries of a category with player and person.
     *
     * @return list<TournamentEntry>
     */
    public function findWithPlayers(Competition $tournament, Category $category): array
    {
        return self::resultsOf(
            $this
                ->createQueryBuilder('e')
                ->join('e.player', 'p')
                ->join('p.person', 'person')
                ->addSelect('p', 'person')
                ->andWhere('e.competition = :tournament')
                ->andWhere('e.category = :category')
                ->setParameter('tournament', $tournament)
                ->setParameter('category', $category)
                ->getQuery()
                ->getResult(),
            TournamentEntry::class,
        );
    }

    /**
     * All entries of the tournament with player, person and category.
     *
     * @return list<TournamentEntry>
     */
    public function findAllWithPlayers(Competition $tournament): array
    {
        return self::resultsOf(
            $this
                ->createQueryBuilder('e')
                ->join('e.player', 'p')
                ->join('p.person', 'person')
                ->leftJoin('e.category', 'cat')
                ->addSelect('p', 'person', 'cat')
                ->andWhere('e.competition = :tournament')
                ->setParameter('tournament', $tournament)
                ->getQuery()
                ->getResult(),
            TournamentEntry::class,
        );
    }
}
