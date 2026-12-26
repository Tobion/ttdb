<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Competition\CompetitionType;
use App\Entity\Category;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\Team;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Team>
 */
final class TeamRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Team::class);
    }

    public function highestNumber(Competition $competition, Club $club): int
    {
        $numbers = array_map(static fn(Team $team): int => $team->number, $this->findBy([
            'competition' => $competition,
            'club' => $club,
        ]));

        return [] === $numbers ? 0 : max($numbers);
    }

    /**
     * DQL condition for a team the TK still has to assign: a league team without group, a cup team without
     * category (withdrawn teams need nothing). Root alias "entity", competition joined as "competition".
     */
    public const string UNASSIGNED =
        '(entity.withdrawnAt IS NULL AND ((competition.type = :leagueType AND entity.group IS NULL)'
            . ' OR (competition.type = :cupType AND entity.category IS NULL)))';

    /**
     * Teams the TK still has to assign (see {@see UNASSIGNED}), newest season first, with their players.
     *
     * @return list<Team>
     */
    public function findUnassigned(): array
    {
        $query = $this
            ->createQueryBuilder('entity')
            ->join('entity.competition', 'competition')
            ->join('competition.season', 'season')
            ->join('entity.club', 'club')
            ->leftJoin('entity.category', 'category')
            ->leftJoin('entity.teamPlayers', 'teamPlayer')
            ->leftJoin('teamPlayer.player', 'player')
            ->leftJoin('player.person', 'person')
            ->addSelect('competition', 'season', 'club', 'category', 'teamPlayer', 'player', 'person')
            ->andWhere(self::UNASSIGNED)
            ->setParameter('leagueType', CompetitionType::League)
            ->setParameter('cupType', CompetitionType::Cup)
            ->orderBy('season.startsOn', SortDirection::Descending)
            ->addOrderBy('competition.type', SortDirection::Ascending)
            ->addOrderBy('club.name', SortDirection::Ascending)
            ->addOrderBy('entity.number', SortDirection::Ascending)
            ->getQuery();

        return self::resultsOf($query->getResult(), Team::class);
    }

    public function findTeamOfPlayer(Competition $competition, Player $player): ?Team
    {
        $query = $this
            ->createQueryBuilder('t')
            ->join('t.teamPlayers', 'tp')
            ->andWhere('t.competition = :competition')
            ->andWhere('tp.player = :player')
            ->setParameter('competition', $competition)
            ->setParameter('player', $player)
            ->setMaxResults(1)
            ->getQuery();

        return self::resultsOf($query->getResult(), Team::class)[0] ?? null;
    }

    /**
     * @return list<Team> sorted by competition type and number
     */
    public function findByClubAndSeason(Club $club, Season $season): array
    {
        $query = $this
            ->createQueryBuilder('t')
            ->join('t.competition', 'c')
            ->leftJoin('t.category', 'cat')
            ->leftJoin('t.group', 'grp')
            ->leftJoin('t.teamPlayers', 'tp')
            ->addSelect('c', 'cat', 'grp', 'tp')
            ->andWhere('t.club = :club')
            ->andWhere('c.season = :season')
            ->setParameter('club', $club)
            ->setParameter('season', $season)
            ->orderBy('c.type', SortDirection::Descending)
            ->addOrderBy('t.number', SortDirection::Ascending)
            ->getQuery();

        return self::resultsOf($query->getResult(), Team::class);
    }

    /**
     * A league team with its regular players and their names (team page, player usage, team feed); null for an
     * unknown id or a cup team (cup teams have no page of their own).
     */
    public function findLeagueTeam(string $id): ?Team
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        $query = $this
            ->createQueryBuilder('t')
            ->join('t.competition', 'c')
            ->join('t.club', 'club')
            // No row limit with a fetch-joined collection: the id is unique.
            ->leftJoin('t.teamPlayers', 'tp')
            ->leftJoin('tp.player', 'p')
            ->leftJoin('p.person', 'person')
            ->addSelect('c', 'club', 'tp', 'p', 'person')
            ->andWhere('t.id = :id')
            ->andWhere('c.type = :league')
            ->setParameter('id', $id)
            ->setParameter('league', CompetitionType::League)
            ->getQuery();

        return self::resultsOf($query->getResult(), Team::class)[0] ?? null;
    }

    /**
     * The same team in another season (season switcher): the league team of the club with the same number in a
     * league with the same team prefix (e.g. the seniors' "S1" again).
     */
    public function findSameLeagueTeam(Team $team, Season $season): ?Team
    {
        foreach ($this->findBy(['club' => $team->club, 'number' => $team->number]) as $candidate) {
            if (
                $candidate->competition->season === $season
                && CompetitionType::League === $candidate->competition->type
                && $candidate->competition->teamPrefix === $team->competition->teamPrefix
            ) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Teams (league and cup) in which the player is a registered regular player in the season.
     *
     * @return list<Team>
     */
    public function findRegularTeamsOf(Player $player, Season $season): array
    {
        $query = $this
            ->createQueryBuilder('t')
            ->join('t.teamPlayers', 'tp')
            ->join('t.competition', 'c')
            ->join('t.club', 'club')
            ->addSelect('c', 'club')
            ->andWhere('tp.player = :player')
            ->andWhere('c.season = :season')
            ->setParameter('player', $player)
            ->setParameter('season', $season)
            ->orderBy('c.type', SortDirection::Descending)
            ->getQuery();

        return self::resultsOf($query->getResult(), Team::class);
    }

    /**
     * Teams the person is (or was) captain of, newest season first, with competition, season and club.
     *
     * @return list<Team>
     */
    public function findCaptainedBy(Person $person): array
    {
        $query = $this
            ->createQueryBuilder('t')
            ->join('t.competition', 'competition')
            ->join('competition.season', 'season')
            ->join('t.club', 'club')
            ->addSelect('competition', 'season', 'club')
            ->andWhere('t.captain = :person')
            ->setParameter('person', $person)
            ->orderBy('season.startsOn', SortDirection::Descending)
            ->addOrderBy('club.shortName')
            ->addOrderBy('t.number')
            ->getQuery();

        return self::resultsOf($query->getResult(), Team::class);
    }

    /**
     * Whether the person is captain of a team, not withdrawn, in a season that ends on the day or later.
     */
    public function isCaptainInSeasonEndingFrom(Person $person, \DateTimeImmutable $day): bool
    {
        return [] !== $this
            ->createQueryBuilder('t')
            ->select('t.id')
            ->join('t.competition', 'c')
            ->join('c.season', 's')
            ->andWhere('t.captain = :person')
            ->andWhere('t.withdrawnAt IS NULL')
            ->andWhere('s.endsOn >= :day')
            ->setParameter('person', $person)
            ->setParameter('day', $day, Types::DATE_IMMUTABLE)
            ->setMaxResults(1)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Teams of a category with club and players (cup page) in one query.
     *
     * @return list<Team>
     */
    public function findByCategoryWithPlayers(Category $category): array
    {
        return self::resultsOf(
            $this
                ->createQueryBuilder('t')
                ->join('t.club', 'c')
                ->leftJoin('t.teamPlayers', 'tp')
                ->leftJoin('tp.player', 'p')
                ->leftJoin('p.person', 'person')
                ->addSelect('c', 'tp', 'p', 'person')
                ->andWhere('t.category = :category')
                ->setParameter('category', $category)
                ->getQuery()
                ->getResult(),
            Team::class,
        );
    }

    /**
     * Teams of league groups with their clubs (team names) in one query.
     *
     * @param list<MatchGroup> $groups
     *
     * @return list<Team>
     */
    public function findByGroupsWithClub(array $groups): array
    {
        if ([] === $groups) {
            return [];
        }

        return self::resultsOf(
            $this
                ->createQueryBuilder('t')
                ->join('t.club', 'c')
                ->addSelect('c')
                ->andWhere('t.group IN (:groups)')
                ->setParameter('groups', $groups)
                ->getQuery()
                ->getResult(),
            Team::class,
        );
    }
}
