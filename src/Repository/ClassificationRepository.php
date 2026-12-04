<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Classification;
use App\Entity\Player;
use App\Entity\Season;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Order;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Classification>
 */
final class ClassificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Classification::class);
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
}
