<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\TournamentEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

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

    /**
     * Entries of the club's players (registered for the club in the tournament's season) per tournament
     * of the season, in one query.
     *
     * @return array<string, int> tournament id => entries (tournaments without entries left out)
     */
    public function countByClub(Club $club, Season $season): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<'SQL'
                    SELECT e.competition_id, COUNT(*) AS entries
                    FROM tournament_entry e
                    JOIN competition c ON c.id = e.competition_id
                    JOIN player_registration r ON r.player_id = e.player_id AND r.season_id = c.season_id
                    WHERE c.season_id = :season AND r.club_id = :club
                    GROUP BY e.competition_id
                    SQL,
                ['season' => $season->id->toRfc4122(), 'club' => $club->id->toRfc4122()],
            );
        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row['competition_id']] = (int) $row['entries'];
        }

        return $counts;
    }

    /**
     * The players' entries in the season's tournaments with tournament and category, in one query.
     *
     * @param list<Player> $players
     *
     * @return array<string, list<TournamentEntry>> by player id
     */
    public function findBySeasonForPlayers(Season $season, array $players): array
    {
        if ([] === $players) {
            return [];
        }

        $entries = self::resultsOf(
            $this
                ->createQueryBuilder('e')
                ->join('e.competition', 'c')
                ->leftJoin('e.category', 'cat')
                ->addSelect('c', 'cat')
                ->andWhere('c.season = :season')
                ->andWhere('e.player IN (:players)')
                ->setParameter('season', $season)
                ->setParameter('players', $players)
                ->orderBy('c.name', SortDirection::Ascending)
                ->getQuery()
                ->getResult(),
            TournamentEntry::class,
        );
        $byPlayer = [];

        foreach ($entries as $entry) {
            $byPlayer[$entry->player->id->toRfc4122()][] = $entry;
        }

        return $byPlayer;
    }
}
