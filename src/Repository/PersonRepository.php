<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AppUser;
use App\Entity\Person;
use App\Entity\Player;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Person>
 */
final class PersonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Person::class);
    }

    /**
     * The person an account with this email address belongs to: the only person without an account with
     * that email – or, if there are several, the only one of them who is a player. Null if none or ambiguous.
     */
    public function findOneForAccount(string $email): ?Person
    {
        /** @var list<array{0: Person, player: bool}> $rows */
        $rows = $this
            ->createQueryBuilder('p')
            ->addSelect(sprintf(
                '(CASE WHEN EXISTS (SELECT 1 FROM %s pl WHERE pl.person = p) THEN true ELSE false END) AS player',
                Player::class,
            ))
            ->andWhere('LOWER(p.email) = :email')
            ->andWhere(sprintf('NOT EXISTS (SELECT 1 FROM %s u WHERE u.person = p)', AppUser::class))
            ->setParameter('email', mb_strtolower(trim($email)))
            ->getQuery()
            ->getResult();

        if (1 === count($rows)) {
            return $rows[0][0];
        }

        $players = array_values(array_filter($rows, static fn(array $row): bool => $row['player']));

        return 1 === count($players) ? $players[0][0] : null;
    }
}
