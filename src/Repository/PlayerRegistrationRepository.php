<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Player\RegistrationStatus;
use App\Entity\Club;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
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

    /**
     * The club short names of players in a season, in one query.
     *
     * @param list<Player> $players
     *
     * @return array<string, string> by player id (RFC 4122)
     */
    public function clubNamesOf(array $players, Season $season): array
    {
        if ([] === $players) {
            return [];
        }

        $rows = $this
            ->getEntityManager()
            ->getConnection()
            ->fetchAllAssociative(<<<'SQL'
                SELECT r.player_id, c.short_name FROM player_registration r JOIN club c ON c.id = r.club_id
                WHERE r.season_id = :season AND r.player_id IN (:players)
                SQL, [
                'season' => $season->id->toRfc4122(),
                'players' => array_map(static fn(Player $player): string => $player->id->toRfc4122(), $players),
            ], ['players' => ArrayParameterType::STRING]);
        $names = [];

        foreach ($rows as $row) {
            $names[(string) $row['player_id']] = (string) $row['short_name'];
        }

        return $names;
    }

    /**
     * The players' registrations in a season with their clubs, in one query.
     *
     * @param list<Player> $players
     *
     * @return array<string, PlayerRegistration> by player id
     */
    public function findForPlayers(array $players, Season $season): array
    {
        if ([] === $players) {
            return [];
        }

        $registrations = self::resultsOf(
            $this
                ->createQueryBuilder('r')
                ->join('r.club', 'c')
                ->addSelect('c')
                ->andWhere('r.player IN (:players)')
                ->andWhere('r.season = :season')
                ->setParameter('players', $players)
                ->setParameter('season', $season)
                ->getQuery()
                ->getResult(),
            PlayerRegistration::class,
        );
        $result = [];

        foreach ($registrations as $registration) {
            $result[$registration->player->id->toRfc4122()] = $registration;
        }

        return $result;
    }

    /**
     * @param list<Club> $clubs
     */
    public function isRegisteredForOneOf(Person $person, array $clubs, Season $season): bool
    {
        return [] !== $this
            ->createQueryBuilder('r')
            ->select('r.id')
            ->join('r.player', 'p')
            ->andWhere('p.person = :person')
            ->andWhere('r.club IN (:clubs)')
            ->andWhere('r.season = :season')
            ->setParameter('person', $person)
            ->setParameter('clubs', $clubs)
            ->setParameter('season', $season)
            ->setMaxResults(1)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Whether the person is a player with a confirmed registration in a season that ends on the day or later.
     */
    public function isConfirmedInSeasonEndingFrom(Person $person, \DateTimeImmutable $day): bool
    {
        return [] !== $this
            ->createQueryBuilder('r')
            ->select('r.id')
            ->join('r.player', 'p')
            ->join('r.season', 's')
            ->andWhere('p.person = :person')
            ->andWhere('r.status = :confirmed')
            ->andWhere('s.endsOn >= :day')
            ->setParameter('person', $person)
            ->setParameter('confirmed', RegistrationStatus::Confirmed)
            ->setParameter('day', $day, Types::DATE_IMMUTABLE)
            ->setMaxResults(1)
            ->getQuery()
            ->getArrayResult();
    }

    public function findFor(Player $player, Season $season): ?PlayerRegistration
    {
        return $this->findOneBy(['player' => $player, 'season' => $season]);
    }
}
