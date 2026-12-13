<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Classification;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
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
     * The classification in effect on the given day: the newest decision (latest setAt) among those
     * already valid on that day. A later decision replaces earlier ones from its validFrom on.
     */
    public function findEffective(Player $player, \DateTimeImmutable $on): ?Classification
    {
        $criteria = Criteria::create()
            ->where(Criteria::expr()->eq('player', $player))
            ->andWhere(Criteria::expr()->lte('validFrom', $on->setTime(hour: 0, minute: 0)))
            ->orderBy(['setAt' => Order::Descending, 'id' => Order::Descending])
            ->setMaxResults(1);

        $first = $this->matching($criteria)->first();

        return false === $first ? null : $first;
    }

    /**
     * All classifications of the given players valid by the day (to find the one in effect on it in PHP, see
     * {@see findEffective()} for the rule).
     *
     * @param list<Player> $players
     *
     * @return list<Classification>
     */
    public function findForPlayers(array $players, ?\DateTimeImmutable $validBy = null): array
    {
        if ([] === $players) {
            return [];
        }

        $builder = $this
            ->createQueryBuilder('c')
            ->andWhere('c.player IN (:players)')
            ->setParameter('players', $players);

        if (null !== $validBy) {
            $builder->andWhere('c.validFrom <= :validBy')->setParameter(
                'validBy',
                $validBy->setTime(hour: 0, minute: 0),
                Types::DATE_IMMUTABLE,
            );
        }

        return self::resultsOf($builder->getQuery()->getResult(), Classification::class);
    }

    /**
     * All classifications valid by the day of the players registered in the season (lists over a season).
     *
     * @return list<Classification>
     */
    public function findForPlayersOfSeason(Season $season, \DateTimeImmutable $validBy): array
    {
        $query = $this
            ->createQueryBuilder('c')
            ->andWhere('c.validFrom <= :validBy')
            ->andWhere(
                'EXISTS (SELECT 1 FROM '
                . PlayerRegistration::class
                . ' r WHERE r.player = c.player AND r.season = :season)',
            )
            ->setParameter('validBy', $validBy->setTime(hour: 0, minute: 0), Types::DATE_IMMUTABLE)
            ->setParameter('season', $season)
            ->getQuery();

        return self::resultsOf($query->getResult(), Classification::class);
    }
}
