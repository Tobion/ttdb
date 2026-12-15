<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupEntry;
use App\Entity\TournamentRound;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<TournamentGroup>
 */
final class TournamentGroupRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TournamentGroup::class);
    }

    public function findOneByCompetition(Competition $tournament): ?TournamentGroup
    {
        $query = $this
            ->createQueryBuilder('g')
            ->join('g.round', 'r')
            ->andWhere('r.competition = :tournament')
            ->setParameter('tournament', $tournament)
            ->setMaxResults(1)
            ->getQuery();

        return self::resultsOf($query->getResult(), TournamentGroup::class)[0] ?? null;
    }

    /**
     * All groups of a category (every round) with their players, games, game players and sets – in two
     * queries instead of one per group and game.
     *
     * @return list<TournamentGroup> by round, then name
     */
    public function findByCategoryWithResults(Category $category): array
    {
        $groups = self::resultsOf(
            $this
                ->createQueryBuilder('g')
                ->join('g.round', 'r')
                ->leftJoin('g.entries', 'ge')
                ->leftJoin('ge.entry', 'e')
                ->leftJoin('e.player', 'p')
                ->leftJoin('p.person', 'person')
                ->leftJoin('g.leader', 'leader')
                ->leftJoin('g.venue', 'venue')
                ->addSelect('r', 'ge', 'e', 'p', 'person', 'leader', 'venue')
                ->andWhere('g.category = :category')
                ->setParameter('category', $category)
                ->orderBy('r.number', SortDirection::Ascending)
                ->addOrderBy('g.name', SortDirection::Ascending)
                ->getQuery()
                ->getResult(),
            TournamentGroup::class,
        );

        $this->loadGames($groups);

        return $groups;
    }

    /**
     * The published groups of a round (all categories) with players and games, e.g. the finals for the
     * winners on the season overview.
     *
     * @return list<TournamentGroup>
     */
    public function findPublishedByRoundWithResults(TournamentRound $round): array
    {
        $groups = self::resultsOf(
            $this
                ->createQueryBuilder('g')
                ->leftJoin('g.entries', 'ge')
                ->leftJoin('ge.entry', 'e')
                ->leftJoin('e.player', 'p')
                ->leftJoin('p.person', 'person')
                ->addSelect('ge', 'e', 'p', 'person')
                ->andWhere('g.round = :round')
                ->andWhere('g.publishedAt IS NOT NULL')
                ->setParameter('round', $round)
                ->orderBy('g.name', SortDirection::Ascending)
                ->getQuery()
                ->getResult(),
            TournamentGroup::class,
        );

        $this->loadGames($groups);

        return $groups;
    }

    /**
     * Loads a group's players, games, game players and sets (for the group page) in two queries.
     */
    public function loadDetails(TournamentGroup $group): void
    {
        $this
            ->createQueryBuilder('g')
            ->leftJoin('g.entries', 'ge')
            ->leftJoin('ge.entry', 'e')
            ->leftJoin('e.player', 'p')
            ->leftJoin('p.person', 'person')
            ->addSelect('ge', 'e', 'p', 'person')
            ->andWhere('g = :group')
            ->setParameter('group', $group)
            ->getQuery()
            ->getResult();
        $this->loadGames([$group]);
    }

    /**
     * Fills the groups' games (with players and sets) in the identity map.
     *
     * @param list<TournamentGroup> $groups
     */
    private function loadGames(array $groups): void
    {
        if ([] === $groups) {
            return;
        }

        $this
            ->createQueryBuilder('g')
            ->leftJoin('g.games', 'game')
            ->leftJoin('game.players', 'gp')
            ->leftJoin('game.sets', 's')
            ->addSelect('game', 'gp', 's')
            ->andWhere('g IN (:groups)')
            ->setParameter('groups', $groups)
            ->getQuery()
            ->getResult();
    }

    /**
     * Groups of a round and category, by name.
     *
     * @return list<TournamentGroup>
     */
    public function findByRoundAndCategory(TournamentRound $round, Category $category): array
    {
        return self::resultsOf(
            $this
                ->createQueryBuilder('g')
                ->leftJoin('g.entries', 'ge')
                ->leftJoin('ge.entry', 'e')
                ->leftJoin('e.player', 'p')
                ->leftJoin('p.person', 'person')
                ->addSelect('ge', 'e', 'p', 'person')
                ->andWhere('g.round = :round')
                ->andWhere('g.category = :category')
                ->setParameter('round', $round)
                ->setParameter('category', $category)
                ->orderBy('g.name', SortDirection::Ascending)
                ->getQuery()
                ->getResult(),
            TournamentGroup::class,
        );
    }

    /**
     * Groups the entry is a player of (all rounds, drafts included), with their memberships.
     *
     * @return list<TournamentGroup>
     */
    public function findByEntry(TournamentEntry $entry): array
    {
        return self::resultsOf(
            $this
                ->createQueryBuilder('g')
                ->leftJoin('g.entries', 'ge')
                ->addSelect('ge')
                ->andWhere(
                    'g IN (SELECT IDENTITY(mine.group) FROM '
                    . TournamentGroupEntry::class
                    . ' mine WHERE mine.entry = :entry)',
                )
                ->setParameter('entry', $entry)
                ->getQuery()
                ->getResult(),
            TournamentGroup::class,
        );
    }

    /**
     * Entries of the tournament that are players of a published group (they cannot be withdrawn).
     *
     * @return array<string, true> entry id => true
     */
    public function publishedEntryIds(Competition $tournament): array
    {
        $ids = $this
            ->getEntityManager()
            ->createQueryBuilder()
            ->select('IDENTITY(ge.entry) AS entry')
            ->distinct()
            ->from(TournamentGroupEntry::class, 'ge')
            ->join('ge.group', 'g')
            ->join('g.round', 'r')
            ->andWhere('r.competition = :tournament')
            ->andWhere('g.publishedAt IS NOT NULL')
            ->setParameter('tournament', $tournament)
            ->getQuery()
            ->getSingleColumnResult();

        return array_fill_keys(array_map(strval(...), $ids), value: true);
    }
}
