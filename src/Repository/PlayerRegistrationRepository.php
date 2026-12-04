<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PlayerRegistration>
 */
final class PlayerRegistrationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PlayerRegistration::class);
    }

    public function findFor(Player $player, Season $season): ?PlayerRegistration
    {
        return $this->findOneBy(['player' => $player, 'season' => $season]);
    }
}
