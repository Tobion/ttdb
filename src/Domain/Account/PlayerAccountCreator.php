<?php

declare(strict_types=1);

namespace App\Domain\Account;

use App\Entity\AppUser;
use App\Entity\Person;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\TeamRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Creates the account of a player or captain the first time they ask for a login link (SPEC §3), so the TK doesn't have
 * to: for players with a confirmed registration and captains of a team in a season that isn't over. The account has no
 * role; the login e-mail is the person's contact e-mail at that time.
 */
final readonly class PlayerAccountCreator
{
    public function __construct(
        private PlayerRegistrationRepository $registrations,
        private TeamRepository $teams,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * @param Person $person without an account
     *
     * @return ?AppUser null if the person can't have one
     */
    public function create(Person $person): ?AppUser
    {
        $email = $person->email;

        // The form's check of the address is a bit more lenient than the account's.
        if (null === $email || false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $today = $this->clock->now()->setTime(hour: 0, minute: 0);

        if (
            !$this->registrations->isConfirmedInSeasonEndingFrom($person, $today)
            && !$this->teams->isCaptainInSeasonEndingFrom($person, $today)
        ) {
            return null;
        }

        $user = new AppUser($person, $email);
        $this->entityManager->persist($user);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Asked twice at the same moment (double click): the other request has created it and sends the link.
            return null;
        }

        return $user;
    }
}
