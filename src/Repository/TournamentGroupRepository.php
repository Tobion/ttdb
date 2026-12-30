<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\Person;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupEntry;
use App\Entity\TournamentRound;
use App\Form\Schedule\ScheduleFilter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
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

    /**
     * Tournament groups whose results a person entered first with one of their accounts (career page,
     * SPEC §2.5); TK corrections don't count.
     */
    public function countEnteredBy(Person $person): int
    {
        return (int) $this
            ->createQueryBuilder('g')
            ->select('COUNT(g.id)')
            ->join('g.enteredBy', 'u')
            ->andWhere('u.person = :person')
            ->setParameter('person', $person)
            ->getQuery()
            ->getSingleScalarResult();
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
     * Published groups of the current seasons scheduled in [from, to) without any game result and not yet
     * reminded (SPEC §2.2, result reminder), with the group leader.
     *
     * @return list<TournamentGroup> by date
     */
    public function findAwaitingReminder(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $query = $this
            ->withoutResultsInCurrentSeasons()
            ->andWhere('g.scheduledAt >= :from AND g.scheduledAt < :to')
            ->andWhere('g.reminderSentAt IS NULL')
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery();

        return self::resultsOf($query->getResult(), TournamentGroup::class);
    }

    /**
     * Published groups of the current seasons scheduled before the given time without any game result (admin
     * dashboard: overdue results).
     *
     * @return list<TournamentGroup> oldest first
     */
    public function findOverdue(\DateTimeImmutable $before): array
    {
        $query = $this
            ->withoutResultsInCurrentSeasons()
            ->andWhere('g.scheduledAt < :before')
            ->setParameter('before', $before, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery();

        return self::resultsOf($query->getResult(), TournamentGroup::class);
    }

    /**
     * Published groups of the seasons for the home page lists, with their players and games: scheduled in
     * [from, to), and before that those still without any game result.
     *
     * @param list<Season> $seasons
     *
     * @return list<TournamentGroup> by date
     */
    public function findForOverview(array $seasons, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        if ([] === $seasons) {
            return [];
        }

        $query = $this
            ->listQuery()
            ->andWhere('c.season IN (:seasons)')
            ->andWhere('g.scheduledAt < :to')
            ->andWhere('g.scheduledAt >= :from OR g.games IS EMPTY')
            ->setParameter('seasons', $seasons)
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery();
        $groups = self::resultsOf($query->getResult(), TournamentGroup::class);
        $this->loadGames($groups);

        return $groups;
    }

    /**
     * Published groups for the season schedule, with their players and games. The club filter finds the groups
     * with a player registered for the club in the season; teams don't play in tournaments.
     *
     * @return list<TournamentGroup> by date
     */
    public function findForSchedule(Season $season, ScheduleFilter $filter): array
    {
        if (null !== $filter->team) {
            return [];
        }

        $builder = $this->listQuery()->andWhere('c.season = :season')->setParameter('season', $season);

        if (null !== $filter->club) {
            // A subquery: the group keeps its other players.
            $builder->andWhere(
                'EXISTS (SELECT 1 FROM '
                . TournamentGroupEntry::class
                . ' cge JOIN cge.entry ce JOIN '
                . PlayerRegistration::class
                . ' reg WITH reg.player = ce.player'
                . ' WHERE cge.group = g AND reg.season = :season AND reg.club = :club)',
            )->setParameter('club', $filter->club);
        }

        if (null !== $filter->category) {
            $builder->andWhere('g.category = :category')->setParameter('category', $filter->category);
        }

        if (null !== $filter->from) {
            $builder->andWhere('g.scheduledAt >= :from')->setParameter(
                'from',
                $filter->from->setTime(0, 0),
                Types::DATETIMETZ_IMMUTABLE,
            );
        }

        if (null !== $filter->to) {
            $builder->andWhere('g.scheduledAt < :to')->setParameter(
                'to',
                $filter->to->setTime(0, 0)->modify('+1 day'),
                Types::DATETIMETZ_IMMUTABLE,
            );
        }

        $groups = self::resultsOf($builder->getQuery()->getResult(), TournamentGroup::class);
        $this->loadGames($groups);

        return $groups;
    }

    /**
     * Published groups with everything a match list shows except the games (see loadGames()), by date.
     */
    private function listQuery(): QueryBuilder
    {
        return $this
            ->createQueryBuilder('g')
            ->join('g.round', 'r')
            ->join('r.competition', 'c')
            ->join('c.season', 's')
            ->join('s.region', 'region')
            ->join('g.category', 'cat')
            ->leftJoin('g.entries', 'ge')
            ->leftJoin('ge.entry', 'e')
            ->leftJoin('e.player', 'p')
            ->leftJoin('p.person', 'person')
            ->addSelect('r', 'c', 's', 'region', 'cat', 'ge', 'e', 'p', 'person')
            ->andWhere('g.publishedAt IS NOT NULL')
            ->orderBy('g.scheduledAt', SortDirection::Ascending)
            ->addOrderBy('g.name', SortDirection::Ascending);
    }

    private function withoutResultsInCurrentSeasons(): QueryBuilder
    {
        return $this
            ->createQueryBuilder('g')
            ->join('g.round', 'r')
            ->join('r.competition', 'c')
            ->join('c.season', 's')
            ->join('g.category', 'cat')
            ->leftJoin('g.leader', 'leader')
            ->leftJoin('leader.player', 'p')
            ->leftJoin('p.person', 'person')
            ->addSelect('r', 'c', 's', 'cat', 'leader', 'p', 'person')
            ->andWhere('s.current = true')
            ->andWhere('g.publishedAt IS NOT NULL')
            ->andWhere('g.scheduledAt IS NOT NULL')
            ->andWhere('g.games IS EMPTY')
            ->orderBy('g.scheduledAt', SortDirection::Ascending)
            ->addOrderBy('g.id', SortDirection::Ascending);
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
                ->getQuery()
                ->getResult(),
            TournamentGroup::class,
        );

        $this->loadGames($groups);
        usort($groups, static fn(TournamentGroup $a, TournamentGroup $b): int => $a->round->number === $b->round->number
            ? strnatcasecmp($a->name, $b->name)
            : $a->round->number <=> $b->round->number);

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
     * Groups of a round and category, by name (Gruppe 2 before Gruppe 10).
     *
     * @return list<TournamentGroup>
     */
    public function findByRoundAndCategory(TournamentRound $round, Category $category): array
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
                ->andWhere('g.category = :category')
                ->setParameter('round', $round)
                ->setParameter('category', $category)
                ->getQuery()
                ->getResult(),
            TournamentGroup::class,
        );
        usort($groups, static fn(TournamentGroup $a, TournamentGroup $b): int => strnatcasecmp($a->name, $b->name));

        return $groups;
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
