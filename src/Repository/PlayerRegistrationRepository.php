<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Club;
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
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PlayerRegistration::class);
    }

    /**
     * @return list<PlayerRegistration> sorted by player name
     */
    public function findByClubAndSeason(Club $club, Season $season): array
    {
        $query = $this
            ->createQueryBuilder('r')
            ->join('r.player', 'p')
            ->join('p.person', 'person')
            ->addSelect('p', 'person')
            ->andWhere('r.club = :club')
            ->andWhere('r.season = :season')
            ->setParameter('club', $club)
            ->setParameter('season', $season)
            ->orderBy('person.lastName')
            ->addOrderBy('person.firstName')
            ->getQuery();

        return self::resultsOf($query->getResult(), PlayerRegistration::class);
    }

    public function findFor(Player $player, Season $season): ?PlayerRegistration
    {
        return $this->findOneBy(['player' => $player, 'season' => $season]);
    }
}
