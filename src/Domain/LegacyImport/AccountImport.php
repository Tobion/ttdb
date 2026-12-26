<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Entity\AppUser;
use App\Repository\AppUserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Login accounts for the clubs' responsible persons (Clubs.ClTkChef → Offizielle) as club admins of their
 * club (decided 2026-12-08) – only for a running season (today within it): importing the old seasons must not
 * make every responsible person since 2006 a club admin. An account is found again by email or by person (an
 * old season may have another email), so a repeated import creates no duplicates. No email is sent: the TK
 * sends the login links when the app goes live.
 */
final readonly class AccountImport
{
    public function __construct(
        private AppUserRepository $users,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function import(SeasonImport $import): void
    {
        $today = $this->clock->now()->setTime(hour: 0, minute: 0);

        if ($today < $import->season->startsOn || $today > $import->season->endsOn) {
            $import->report->note('No accounts: the season is not running (club admins of old seasons stay out).');

            return;
        }

        foreach ($import->source->rows(LegacyTable::Clubs) as $row) {
            $club = $import->clubs[$row->int('ClNr')] ?? null;
            // Of an official entered several times, the record with the e-mail address gets the account.
            $person = $import->officialEmailHolders[$row->int('ClTkChef')] ?? null;
            $email = $person?->email;

            if (null === $club || null === $person || null === $email) {
                continue;
            }

            $user = $this->users->findOneBy(['email' => $email]) ?? $this->users->findOneBy(['person' => $person]);

            if (null === $user) {
                $user = new AppUser($person, $email);
                $this->entityManager->persist($user);
                // Found again if the person is responsible for another club too.
                $this->entityManager->flush();
                $import->report->count('accounts');
            }

            if (!$user->isAdminOf($club)) {
                $user->makeAdminOf($club);
                $import->report->count('club admins');
            }
        }

        $this->entityManager->flush();
    }
}
