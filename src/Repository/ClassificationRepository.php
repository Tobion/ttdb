<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Classification;
use App\Entity\Player;
use App\Entity\Season;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
     * The classification in effect: latest validFrom, then latest setAt.
     */
    public function findCurrent(Player $player, Season $season): ?Classification
    {
        return $this->findOneBy(['player' => $player, 'season' => $season], ['validFrom' => 'DESC', 'setAt' => 'DESC']);
    }
}
