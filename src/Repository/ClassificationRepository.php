<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Classification;
use App\Entity\Player;
use App\Entity\Season;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Order;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Classification>
 */
final class ClassificationRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Classification::class);
    }

    /**
     * The final classification of the latest earlier season in which the player was classified
     * (carried over when the player is registered again, SPEC §2.5).
     */
    public function findFinalBefore(Player $player, Season $season): ?Classification
    {
        $query = $this
            ->createQueryBuilder('c')
            ->join('c.season', 's')
            ->andWhere('c.player = :player')
            ->andWhere('s.startsOn < :startsOn')
            ->andWhere('c.validFrom <= s.endsOn')
            ->setParameter('player', $player)
            ->setParameter('startsOn', $season->startsOn, Types::DATE_IMMUTABLE)
            ->orderBy('s.startsOn', 'DESC')
            ->addOrderBy('c.setAt', 'DESC')
            ->addOrderBy('c.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery();

        return self::resultsOf($query->getResult(), Classification::class)[0] ?? null;
    }

    /**
     * The classification in effect on the given day: the newest decision (latest setAt) among those
     * already valid on that day. A later decision replaces earlier ones from its validFrom on.
     */
    public function findEffective(Player $player, Season $season, \DateTimeImmutable $on): ?Classification
    {
        $criteria = Criteria::create()
            ->where(Criteria::expr()->eq('player', $player))
            ->andWhere(Criteria::expr()->eq('season', $season))
            ->andWhere(Criteria::expr()->lte('validFrom', $on->setTime(hour: 0, minute: 0)))
            ->orderBy(['setAt' => Order::Descending, 'id' => Order::Descending])
            ->setMaxResults(1);

        $first = $this->matching($criteria)->first();

        return false === $first ? null : $first;
    }

    /**
     * All classifications of the given players in a season (to find the one in effect on a day in PHP,
     * see {@see findEffective()} for the rule).
     *
     * @param list<Player> $players
     *
     * @return list<Classification>
     */
    public function findForPlayers(array $players, Season $season): array
    {
        if ([] === $players) {
            return [];
        }

        $query = $this
            ->createQueryBuilder('c')
            ->andWhere('c.player IN (:players)')
            ->andWhere('c.season = :season')
            ->setParameter('players', $players)
            ->setParameter('season', $season)
            ->getQuery();

        return self::resultsOf($query->getResult(), Classification::class);
    }
}
