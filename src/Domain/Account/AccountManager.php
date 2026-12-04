<?php

declare(strict_types=1);

namespace App\Domain\Account;

use App\Entity\AppUser;
use App\Entity\Club;
use App\Entity\Person;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates and updates login accounts (TK only, SPEC §3). The caller flushes.
 */
final readonly class AccountManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * @param iterable<Club> $administeredClubs clubs the user manages as club admin (TK-Chef)
     */
    public function create(Person $person, string $email, bool $tk, iterable $administeredClubs): AppUser
    {
        if (null === $person->email) {
            $person->changeContact(
                email: $email,
                phoneMobile: $person->phoneMobile,
                phoneBusiness: $person->phoneBusiness,
                phonePrivate: $person->phonePrivate,
            );
        }

        $user = new AppUser($person, $email);
        $this->entityManager->persist($person);
        $this->entityManager->persist($user);
        $this->update($user, $email, $tk, $administeredClubs);

        return $user;
    }

    /**
     * @param iterable<Club> $administeredClubs
     */
    public function update(AppUser $user, string $email, bool $tk, iterable $administeredClubs): void
    {
        $user->changeEmail($email);
        $user->grantTk($tk);

        $wanted = [];

        foreach ($administeredClubs as $club) {
            $wanted[$club->id->toRfc4122()] = $club;
            $user->makeAdminOf($club);
        }

        foreach ($user->administeredClubs() as $club) {
            if (array_key_exists($club->id->toRfc4122(), $wanted)) {
                continue;
            }

            $user->removeAdminOf($club);
        }
    }
}
