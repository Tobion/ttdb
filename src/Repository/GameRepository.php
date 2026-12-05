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
            ->orderBy('m.scheduledAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->addOrderBy('g.number', 'ASC')
            ->getQuery();

        return self::resultsOf($query->getResult(), Game::class);
    }
}
