<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Match\MatchStatus;
use App\Domain\Schedule\VenueOccupancy;
use App\Entity\Category;
use App\Entity\MatchGroup;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Form\Schedule\ScheduleFilter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<TeamMatch>
 */
final class TeamMatchRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TeamMatch::class);
    }

    /**
     * @return list<TeamMatch> by date (matches without date last)
     */
    public function findByGroup(MatchGroup $group): array
    {
        $query = $this->listQuery()->andWhere('m.group = :group')->setParameter('group', $group)->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * @return list<TeamMatch> by date (matches without date last)
     */
    public function findByTeam(Team $team): array
    {
        $query = $this
            ->listQuery()
            ->andWhere('m.homeTeam = :team OR m.awayTeam = :team')
            ->setParameter('team', $team)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * @return list<TeamMatch> by date (matches without date last)
     */
    public function findForSchedule(Season $season, ScheduleFilter $filter): array
    {
        $builder = $this->listQuery()->andWhere('c.season = :season')->setParameter('season', $season);

        if (null !== $filter->club) {
            $builder->andWhere('home.club = :club OR away.club = :club')->setParameter('club', $filter->club);
        }

        if (null !== $filter->team) {
            $builder->andWhere('m.homeTeam = :team OR m.awayTeam = :team')->setParameter('team', $filter->team);
        }

        if (null !== $filter->category) {
            // By the teams' category: cup matches have no group.
            $builder->andWhere('home.category = :category OR away.category = :category')->setParameter(
                'category',
                $filter->category,
            );
        }

        if (null !== $filter->from) {
            $builder->andWhere('m.scheduledAt >= :from')->setParameter('from', $filter->from->setTime(0, 0));
        }

        if (null !== $filter->to) {
            $builder->andWhere('m.scheduledAt < :to')->setParameter('to', $filter->to->setTime(0, 0)->modify('+1 day'));
        }

        return self::resultsOf($builder->getQuery()->getResult(), TeamMatch::class);
    }

    /**
     * Matches per venue and evening (local date), all competitions, drafts included, cancelled ones not –
     * for the venue capacity of the schedule generator. The given group's matches can be left out (its
     * draft is about to be replaced).
     *
     */
    public function venueOccupancy(?MatchGroup $without = null): VenueOccupancy
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(
                <<<'SQL'
                    SELECT venue_id, (scheduled_at AT TIME ZONE 'Europe/Zurich')::date AS day, COUNT(*) AS matches
                    FROM team_match
                    WHERE venue_id IS NOT NULL AND scheduled_at IS NOT NULL AND status <> :cancelled
                        AND (CAST(:group AS uuid) IS NULL OR group_id IS DISTINCT FROM CAST(:group AS uuid))
                    GROUP BY venue_id, day
                    SQL,
                ['cancelled' => MatchStatus::Cancelled->value, 'group' => $without?->id->toRfc4122()],
            );
        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row['venue_id'] . '|' . (string) $row['day']] = (int) $row['matches'];
        }

        return new VenueOccupancy($counts);
    }

    /**
     * Cup bracket of a category (also a draft: the caller checks publication), by round and slot.
     *
     * @return list<TeamMatch>
     */
    public function findBracket(Category $category): array
    {
        $query = $this
            ->createQueryBuilder('m')
            ->leftJoin('m.homeTeam', 'home')
            ->leftJoin('home.club', 'homeClub')
            ->leftJoin('m.awayTeam', 'away')
            ->leftJoin('away.club', 'awayClub')
            ->leftJoin('m.venue', 'v')
            ->addSelect('home', 'homeClub', 'away', 'awayClub', 'v')
            ->andWhere('m.category = :category')
            ->setParameter('category', $category)
            ->orderBy('m.cupRound', SortDirection::Ascending)
            ->addOrderBy('m.bracketSlot', SortDirection::Ascending)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * @return list<TeamMatch> most recent first
     */
    public function findLatestResults(Season $season, int $limit): array
    {
        $query = $this
            ->listQuery()
            ->andWhere('c.season = :season')
            ->andWhere('m.status IN (:finished)')
            ->setParameter('season', $season)
            ->setParameter('finished', [MatchStatus::Played, MatchStatus::Forfeit])
            ->orderBy('m.scheduledAt', SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * @return list<TeamMatch> open matches from now on, soonest first
     */
    public function findUpcoming(Season $season, \DateTimeImmutable $now, int $limit): array
    {
        $query = $this
            ->listQuery()
            ->andWhere('c.season = :season')
            ->andWhere('m.status IN (:open)')
            ->andWhere('m.scheduledAt >= :now')
            ->setParameter('season', $season)
            ->setParameter('open', [MatchStatus::Scheduled, MatchStatus::Postponed])
            ->setParameter('now', $now)
            ->setMaxResults($limit)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * Published matches of all regions scheduled up to the end of the day that still have no result (warning before
     * freezing the ratings up to that day, SPEC §2.9).
     */
    public function countOpenUntil(\DateTimeImmutable $day): int
    {
        return (int) $this
            ->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->leftJoin('m.group', 'g')
            ->leftJoin('m.category', 'bracket')
            ->andWhere('m.category IS NULL OR bracket.bracketPublishedAt IS NOT NULL')
            ->andWhere('m.group IS NULL OR g.schedulePublishedAt IS NOT NULL')
            ->andWhere('m.homeTeam IS NOT NULL AND m.awayTeam IS NOT NULL')
            ->andWhere('m.status IN (:open)')
            ->andWhere('m.scheduledAt < :end')
            ->setParameter('open', [MatchStatus::Scheduled, MatchStatus::Postponed])
            ->setParameter('end', $day->setTime(hour: 0, minute: 0)->modify('+1 day'))
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Matches with everything a match list shows (teams, clubs, venue, group), by date. Drafts – cup
     * matches of an unpublished bracket (SPEC §2.4), league matches of an unpublished group schedule
     * (SPEC §4) – are left out.
     */
    private function listQuery(): QueryBuilder
    {
        return $this
            ->createQueryBuilder('m')
            ->join('m.competition', 'c')
            ->leftJoin('m.homeTeam', 'home')
            ->leftJoin('home.club', 'homeClub')
            ->leftJoin('m.awayTeam', 'away')
            ->leftJoin('away.club', 'awayClub')
            ->leftJoin('m.venue', 'v')
            ->leftJoin('m.group', 'g')
            ->leftJoin('g.category', 'cat')
            ->leftJoin('m.category', 'bracket')
            ->andWhere('m.category IS NULL OR bracket.bracketPublishedAt IS NOT NULL')
            ->andWhere('m.group IS NULL OR g.schedulePublishedAt IS NOT NULL')
            ->addSelect('c', 'home', 'homeClub', 'away', 'awayClub', 'v', 'g', 'cat')
            ->addSelect('CASE WHEN m.scheduledAt IS NULL THEN 1 ELSE 0 END AS HIDDEN undated')
            ->orderBy('undated', SortDirection::Ascending)
            ->addOrderBy('m.scheduledAt', SortDirection::Ascending)
            ->addOrderBy('m.id', SortDirection::Ascending);
    }

    /**
     * Loads the match's teams, games with players and sets into the identity map (match page and report
     * form): one query instead of one per game.
     */
    public function loadDetails(TeamMatch $match): void
    {
        $this
            ->createQueryBuilder('m')
            ->leftJoin('m.homeTeam', 'home')
            ->leftJoin('home.club', 'homeClub')
            ->leftJoin('m.awayTeam', 'away')
            ->leftJoin('away.club', 'awayClub')
            ->leftJoin('m.games', 'g')
            ->leftJoin('g.players', 'gp')
            ->leftJoin('gp.player', 'p')
            ->leftJoin('p.person', 'person')
            ->leftJoin('g.sets', 's')
            ->addSelect('home', 'homeClub', 'away', 'awayClub', 'g', 'gp', 'p', 'person', 's')
            ->andWhere('m = :match')
            ->setParameter('match', $match)
            ->getQuery()
            ->getResult();
    }
}
