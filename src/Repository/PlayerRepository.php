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
 * @extends ServiceEntityRepository<Player>
 */
final class PlayerRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Player::class);
    }

    /**
     * Players registered for the club in one season but not (yet) in another, e.g. to carry over last
     * season's players.
     *
     * @return list<Player> sorted by name
     */
    public function findRegisteredButNotIn(Club $club, Season $registeredIn, Season $notIn): array
    {
        $queryBuilder = $this->createQueryBuilder('p');
        $queryBuilder
            ->join('p.person', 'person')
            ->addSelect('person')
            ->andWhere($queryBuilder
                ->expr()
                ->exists(
                    'SELECT 1 FROM '
                    . PlayerRegistration::class
                    . ' r1 WHERE r1.player = p AND r1.club = :club AND r1.season = :registeredIn',
                ))
            ->andWhere($queryBuilder->expr()->not(
                $queryBuilder
                    ->expr()
                    ->exists(
                        'SELECT 1 FROM ' . PlayerRegistration::class . ' r2 WHERE r2.player = p AND r2.season = :notIn',
                    ),
            ))
            ->setParameter('club', $club)
            ->setParameter('registeredIn', $registeredIn)
            ->setParameter('notIn', $notIn)
            ->orderBy('person.lastName')
            ->addOrderBy('person.firstName');

        return self::resultsOf($queryBuilder->getQuery()->getResult(), Player::class);
    }

    /**
     * All players without a registration for the season (any club, any earlier season).
     *
     * @return list<Player> sorted by name
     */
    public function findNotRegisteredIn(Season $season): array
    {
        $queryBuilder = $this->createQueryBuilder('p');
        $queryBuilder
            ->join('p.person', 'person')
            ->addSelect('person')
            ->andWhere($queryBuilder->expr()->not(
                $queryBuilder
                    ->expr()
                    ->exists(
                        'SELECT 1 FROM ' . PlayerRegistration::class . ' r WHERE r.player = p AND r.season = :season',
                    ),
            ))
            ->setParameter('season', $season)
            ->orderBy('person.lastName')
            ->addOrderBy('person.firstName');

        return self::resultsOf($queryBuilder->getQuery()->getResult(), Player::class);
    }

    public function findOneByLicenceNumber(int $licenceNumber): ?Player
    {
        return $this->findOneBy(['licenceNumber' => $licenceNumber]);
    }

    /**
     * @param list<string> $ids
     *
     * @return list<Player> with their person (one query)
     */
    public function findWithPerson(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $query = $this
            ->createQueryBuilder('p')
            ->join('p.person', 'person')
            ->addSelect('person')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery();

        return self::resultsOf($query->getResult(), Player::class);
    }
}
