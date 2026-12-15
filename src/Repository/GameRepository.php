<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Match\GameStatus;
use App\Domain\Match\MatchStatus;
use App\Entity\Game;
use App\Entity\GamePlayer;
use App\Entity\Player;
use App\Entity\Season;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Game>
 */
final class GameRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Game::class);
    }

    /**
     * Games the player played (or lost/won by walkover) in a season, with match, teams, all players and
     * sets loaded, newest first.
     *
     * @return list<Game>
     */
    public function findPlayedBy(Player $player, Season $season): array
    {
        $query = $this
            ->createQueryBuilder('g')
            ->join('g.match', 'm')
            ->join('m.competition', 'c')
            ->leftJoin('m.homeTeam', 'home')
            ->leftJoin('home.club', 'homeClub')
            ->leftJoin('m.awayTeam', 'away')
            ->leftJoin('away.club', 'awayClub')
            ->leftJoin('m.group', 'grp')
            ->leftJoin('grp.category', 'cat')
            ->join('g.players', 'gp')
            ->leftJoin('gp.player', 'p')
            ->leftJoin('p.person', 'person')
            ->leftJoin('g.sets', 's')
            ->addSelect('m', 'c', 'home', 'homeClub', 'away', 'awayClub', 'grp', 'cat', 'gp', 'p', 'person', 's')
            ->andWhere('c.season = :season')
            ->andWhere('m.status IN (:finished)')
            ->andWhere('g.status <> :notPlayed')
            ->andWhere('g.id IN (SELECT IDENTITY(me.game) FROM ' . GamePlayer::class . ' me WHERE me.player = :player)')
            ->setParameter('season', $season)
            ->setParameter('finished', [MatchStatus::Played, MatchStatus::Forfeit])
            ->setParameter('notPlayed', GameStatus::NotPlayed)
            ->setParameter('player', $player)
            ->orderBy('m.scheduledAt', SortDirection::Descending)
            ->addOrderBy('m.id', SortDirection::Descending)
            ->addOrderBy('g.number', SortDirection::Ascending)
            ->getQuery();

        return self::resultsOf($query->getResult(), Game::class);
    }

    /**
     * Games the player played in a season's tournaments (published groups only), with group, round,
     * memberships (for annulled games), all players and sets loaded, newest round first.
     *
     * @return list<Game>
     */
    public function findTournamentGamesOf(Player $player, Season $season): array
    {
        $query = $this
            ->createQueryBuilder('g')
            ->join('g.tournamentGroup', 'tg')
            ->join('tg.round', 'r')
            ->join('r.competition', 'c')
            ->join('tg.category', 'cat')
            ->leftJoin('tg.entries', 'ge')
            ->leftJoin('ge.entry', 'e')
            ->join('g.players', 'gp')
            ->leftJoin('gp.player', 'p')
            ->leftJoin('p.person', 'person')
            ->leftJoin('g.sets', 's')
            ->addSelect('tg', 'r', 'c', 'cat', 'ge', 'e', 'gp', 'p', 'person', 's')
            ->andWhere('c.season = :season')
            ->andWhere('tg.publishedAt IS NOT NULL')
            ->andWhere('g.status <> :notPlayed')
            ->andWhere('g.id IN (SELECT IDENTITY(me.game) FROM ' . GamePlayer::class . ' me WHERE me.player = :player)')
            ->setParameter('season', $season)
            ->setParameter('notPlayed', GameStatus::NotPlayed)
            ->setParameter('player', $player)
            ->orderBy('r.number', SortDirection::Descending)
            ->addOrderBy('tg.id', SortDirection::Ascending)
            ->addOrderBy('g.number', SortDirection::Ascending)
            ->getQuery();

        return self::resultsOf($query->getResult(), Game::class);
    }
}
