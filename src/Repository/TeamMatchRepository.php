<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Competition\CompetitionType;
use App\Domain\Match\MatchStatus;
use App\Domain\Schedule\VenueOccupancy;
use App\Entity\Category;
use App\Entity\MatchGroup;
use App\Entity\MatchScoresheet;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\TeamPlayer;
use App\Form\Schedule\ScheduleFilter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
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
     * Published open matches in [from, to) of the teams the players are registered in, with these teams' players.
     *
     * @param list<Player> $players
     *
     * @return list<TeamMatch> by date
     */
    public function findOfPlayersBetween(array $players, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $query = $this
            ->betweenTeamsInCurrentSeasons()
            ->leftJoin('home.teamPlayers', 'htp')
            ->leftJoin('away.teamPlayers', 'atp')
            ->addSelect('htp', 'atp')
            ->andWhere('m.status = :scheduled')
            ->andWhere('m.scheduledAt >= :from AND m.scheduledAt < :to')
            ->andWhere(
                'EXISTS (SELECT 1 FROM '
                . TeamPlayer::class
                . ' tp WHERE (tp.team = home OR tp.team = away) AND tp.player IN (:players))',
            )
            ->setParameter('scheduled', MatchStatus::Scheduled)
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('players', $players)
            ->orderBy('m.scheduledAt', SortDirection::Ascending)
            ->addOrderBy('m.id', SortDirection::Ascending)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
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
     * The number of rounds of every cup bracket.
     *
     * @return array<string, int> category id => rounds
     */
    public function countCupRounds(): array
    {
        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllKeyValue(
                'SELECT category_id, MAX(cup_round) FROM team_match'
                . ' WHERE category_id IS NOT NULL AND cup_round IS NOT NULL GROUP BY category_id',
            );
        $counts = [];

        foreach (array_keys($rows) as $category) {
            $counts[(string) $category] = (int) $rows[$category];
        }

        return $counts;
    }

    /**
     * Matches with a result scheduled in [from, to) (home page: results of the last days).
     *
     * @param list<Season> $seasons
     *
     * @return list<TeamMatch> most recent first
     */
    public function findResultsBetween(array $seasons, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        if ([] === $seasons) {
            return [];
        }

        $query = $this
            ->listQuery()
            ->andWhere('c.season IN (:seasons)')
            ->andWhere('m.status IN (:finished)')
            ->andWhere('m.scheduledAt >= :from AND m.scheduledAt < :to')
            ->setParameter('seasons', $seasons)
            ->setParameter('finished', [MatchStatus::Played, MatchStatus::Forfeit])
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('m.scheduledAt', SortDirection::Descending)
            ->addOrderBy('m.id', SortDirection::Descending)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * Open matches scheduled in [from, to) (home page: matches of the next days).
     *
     * @param list<Season> $seasons
     *
     * @return list<TeamMatch> soonest first
     */
    public function findOpenBetween(array $seasons, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        if ([] === $seasons) {
            return [];
        }

        $query = $this
            ->listQuery()
            ->andWhere('c.season IN (:seasons)')
            ->andWhere('m.status IN (:open)')
            ->andWhere('m.scheduledAt >= :from AND m.scheduledAt < :to')
            ->setParameter('seasons', $seasons)
            ->setParameter('open', [MatchStatus::Scheduled, MatchStatus::Postponed])
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * Matches between two teams that have taken place but still await their result (home page). Postponed matches
     * are left out: their date is no longer valid.
     *
     * @param list<Season> $seasons
     *
     * @return list<TeamMatch> oldest first
     */
    public function findAwaitingResult(array $seasons, \DateTimeImmutable $now): array
    {
        if ([] === $seasons) {
            return [];
        }

        $query = $this
            ->listQuery()
            ->andWhere('c.season IN (:seasons)')
            ->andWhere('m.status = :scheduled')
            ->andWhere('m.scheduledAt < :now')
            ->andWhere('m.homeTeam IS NOT NULL AND m.awayTeam IS NOT NULL')
            ->setParameter('seasons', $seasons)
            ->setParameter('scheduled', MatchStatus::Scheduled)
            ->setParameter('now', $now)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * Match reports (team matches, league and cup) a person entered with one of their accounts (career page,
     * SPEC §2.5); TK corrections don't count, imported results have no reporter.
     */
    public function countEnteredBy(Person $person): int
    {
        return (int) $this
            ->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->join('m.enteredBy', 'u')
            ->andWhere('u.person = :person')
            ->setParameter('person', $person)
            ->getQuery()
            ->getSingleScalarResult();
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
     * Published matches of the current seasons (league and cup) scheduled in [from, to) that are still open with
     * nothing entered – no result, no scoresheet photo – and not yet reminded (SPEC §2.2, result reminder).
     * With the home team's captain and players.
     *
     * @return list<TeamMatch> by date
     */
    public function findAwaitingReminder(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $query = $this
            ->openInCurrentSeasons()
            ->leftJoin('home.captain', 'captain')
            ->leftJoin('home.teamPlayers', 'tp')
            ->leftJoin('tp.player', 'p')
            ->leftJoin('p.person', 'person')
            ->addSelect('captain', 'tp', 'p', 'person')
            ->andWhere('m.scheduledAt >= :from AND m.scheduledAt < :to')
            ->andWhere('m.reminderSentAt IS NULL')
            ->andWhere('NOT EXISTS (SELECT 1 FROM ' . MatchScoresheet::class . ' sheet WHERE sheet.match = m)')
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('to', $to, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * Published matches of the current seasons scheduled before the given time that still have no result
     * (admin dashboard: overdue results).
     *
     * @return list<TeamMatch> oldest first
     */
    public function findOverdue(\DateTimeImmutable $before): array
    {
        $query = $this
            ->openInCurrentSeasons()
            ->leftJoin('home.captain', 'captain')
            ->leftJoin('home.teamPlayers', 'tp')
            ->leftJoin('tp.player', 'p')
            ->leftJoin('p.person', 'person')
            ->addSelect('captain', 'tp', 'p', 'person')
            ->andWhere('m.scheduledAt < :before')
            ->setParameter('before', $before, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * Published open cup matches of the current seasons whose teams are known but have no date yet (admin dashboard).
     *
     * @return list<TeamMatch> by competition, category and round
     */
    public function findCupMatchesWithoutDate(): array
    {
        $query = $this
            ->betweenTeamsInCurrentSeasons()
            ->andWhere('c.type = :cup')
            ->andWhere('m.scheduledAt IS NULL')
            ->andWhere('m.status IN (:open)')
            ->setParameter('cup', CompetitionType::Cup)
            ->setParameter('open', [MatchStatus::Scheduled, MatchStatus::Postponed])
            ->orderBy('c.name', SortDirection::Ascending)
            ->addOrderBy('c.id', SortDirection::Ascending)
            ->addOrderBy('bracket.sort', SortDirection::Ascending)
            ->addOrderBy('m.cupRound', SortDirection::Ascending)
            ->addOrderBy('m.bracketSlot', SortDirection::Ascending)
            ->getQuery();

        return self::resultsOf($query->getResult(), TeamMatch::class);
    }

    /**
     * Published, still scheduled matches (no result) of the current seasons between two teams, by date.
     */
    private function openInCurrentSeasons(): QueryBuilder
    {
        return $this
            ->betweenTeamsInCurrentSeasons()
            ->andWhere('m.status = :scheduled')
            ->andWhere('m.scheduledAt IS NOT NULL')
            ->setParameter('scheduled', MatchStatus::Scheduled)
            ->orderBy('m.scheduledAt', SortDirection::Ascending)
            ->addOrderBy('m.id', SortDirection::Ascending);
    }

    private function betweenTeamsInCurrentSeasons(): QueryBuilder
    {
        return $this
            ->createQueryBuilder('m')
            ->join('m.competition', 'c')
            ->join('c.season', 's')
            ->join('m.homeTeam', 'home')
            ->join('home.club', 'homeClub')
            ->join('m.awayTeam', 'away')
            ->join('away.club', 'awayClub')
            ->leftJoin('m.group', 'g')
            ->leftJoin('g.category', 'cat')
            ->leftJoin('m.category', 'bracket')
            ->addSelect('c', 's', 'home', 'homeClub', 'away', 'awayClub', 'g', 'cat', 'bracket')
            ->andWhere('s.current = true')
            ->andWhere('m.category IS NULL OR bracket.bracketPublishedAt IS NOT NULL')
            ->andWhere('m.group IS NULL OR g.schedulePublishedAt IS NOT NULL');
    }

    /**
     * Matches with everything a match list shows (teams, clubs, venue, group, region), by date. Drafts – cup
     * matches of an unpublished bracket (SPEC §2.4), league matches of an unpublished group schedule
     * (SPEC §4) – are left out.
     */
    private function listQuery(): QueryBuilder
    {
        return $this
            ->createQueryBuilder('m')
            ->join('m.competition', 'c')
            ->join('c.season', 's')
            ->join('s.region', 'r')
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
            ->addSelect('c', 's', 'r', 'home', 'homeClub', 'away', 'awayClub', 'v', 'g', 'cat')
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
