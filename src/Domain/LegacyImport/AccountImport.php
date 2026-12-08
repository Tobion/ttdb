<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Entity\AppUser;
use App\Repository\AppUserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Login accounts for the clubs' responsible persons (Clubs.ClTkChef → Offizielle) as club admins of their
 * club (decided 2026-12-08). Found again by email, so a repeated import creates no duplicates. No email is
 * sent: the TK sends the login links when the app goes live.
 */
final readonly class AccountImport
{
    public function __construct(
        private AppUserRepository $users,
        private EntityManagerInterface $entityManager,
    ) {}

    public function import(SeasonImport $import): void
    {
        foreach ($import->source->rows(LegacyTable::Clubs) as $row) {
            $club = $import->clubs[$row->int('ClNr')] ?? null;
            $person = $import->officials[$row->int('ClTkChef')] ?? null;
            $email = $person?->email;

            if (null === $club || null === $person || null === $email) {
                continue;
            }

            $user = $this->users->findOneBy(['email' => $email]);

            if (null === $user) {
                $user = new AppUser($person, $email);
                $this->entityManager->persist($user);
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
