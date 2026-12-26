<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Entity\Person;
use App\Repository\PersonRepository;

/**
 * An e-mail address belongs to one person only (SPEC §2.1), but the old app has some several times, e.g. an official
 * entered for two clubs: the first person keeps it, the others are imported without it and noted in the report.
 */
final readonly class LegacyEmails
{
    public function __construct(
        private PersonRepository $persons,
    ) {}

    /**
     * The address to store with the person: the given one, or the person's current one if it belongs to another person.
     */
    public function claim(SeasonImport $import, Person $person, ?string $email): ?string
    {
        if (null === $email) {
            return null;
        }

        $email = mb_strtolower(trim($email));
        $holder = $import->emailHolders[$email] ?? $this->persons->findOneByEmail($email) ?? $person;
        $import->emailHolders[$email] = $holder;

        if ($holder === $person) {
            return $email;
        }

        $import->report->note(sprintf(
            'E-mail of %s not imported: it already belongs to %s.',
            $person->fullName,
            $holder->fullName,
        ));

        return $person->email;
    }
}
