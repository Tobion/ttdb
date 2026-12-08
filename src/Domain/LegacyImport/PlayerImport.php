<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Entity\Classification;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Repository\PlayerRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Players of a legacy season (PLAN M16): the player table is cumulative over the seasons; players are found
 * again by licence number. Registered players (DelFlag = 0) get a confirmed registration with their club and
 * the season's classification (SFSClass). A new player's person is the official of the same club and name if
 * there is one (contacts and captains are often players), otherwise a new person.
 */
final readonly class PlayerImport
{
    public function __construct(
        private PlayerRepository $players,
        private EntityManagerInterface $entityManager,
    ) {}

    public function import(SeasonImport $import): void
    {
        $officials = $this->officialsByName($import);
        $start = $import->season->startsOn;

        foreach ($import->source->rows(LegacyTable::Players) as $row) {
            $licence = $row->int('LizNr');

            if ($licence <= 0) {
                continue;
            }

            if ('' === trim($row->string('Vorname')) || '' === trim($row->string('Name'))) {
                $import->report->note(sprintf('Player %d without name skipped.', $licence));

                continue;
            }

            $player = $this->player($row, $officials);
            $import->players[$licence] = $player;
            $import->classifications[$licence] = $row->int('SFSClass');
            $club = $import->clubs[$row->int('ClubNr')] ?? null;

            if (0 !== $row->int('DelFlag') || null === $club) {
                continue;
            }

            $registration = new PlayerRegistration($player, $import->season, $club, $start);
            $registration->markConfirmed($start, null);
            $this->entityManager->persist($registration);
            $import->report->count('registrations');

            if ($row->int('SFSClass') > 0) {
                $this->entityManager->persist(
                    new Classification($player, $import->season, $row->int('SFSClass'), false, $start, $start),
                );
                $import->report->count('classifications');
            }
        }

        $this->entityManager->flush();
    }

    /**
     * @param array<string, Person> $officials
     */
    private function player(LegacyRow $row, array &$officials): Player
    {
        $player = $this->players->findOneByLicenceNumber($row->int('LizNr'));

        if (null === $player) {
            $key = self::nameKey($row->int('ClubNr'), $row->string('Vorname'), $row->string('Name'));
            $person = $officials[$key] ?? new Person($row->string('Vorname'), $row->string('Name'));
            // An official is the person of at most one player.
            unset($officials[$key]);
            $this->entityManager->persist($person);
            $player = new Player($person);
            $player->assignLicenceNumber($row->int('LizNr'));
            $this->entityManager->persist($player);
        }

        $person = $player->person;
        $person->rename($row->string('Vorname'), $row->string('Name'));

        if (null === $person->email && null !== $row->nullableString('EMail')) {
            $person->changeContact(
                $row->nullableString('EMail'),
                $person->phoneMobile,
                $person->phoneBusiness,
                $person->phonePrivate,
            );
        }

        return $player;
    }

    /**
     * Officials by club and name (only unambiguous names).
     *
     * @return array<string, Person>
     */
    private function officialsByName(SeasonImport $import): array
    {
        $byName = [];
        $ambiguous = [];

        foreach ($import->source->rows(LegacyTable::Officials) as $row) {
            $person = $import->officials[$row->int('Nummer')] ?? null;
            $key = self::nameKey($row->int('ClubNr'), $row->string('Vorname'), $row->string('Name'));

            if (null === $person || array_key_exists($key, $byName)) {
                $ambiguous[$key] = true;

                continue;
            }

            $byName[$key] = $person;
        }

        return array_diff_key($byName, $ambiguous);
    }

    private static function nameKey(int $club, string $firstName, string $lastName): string
    {
        return $club . '|' . mb_strtolower($firstName) . '|' . mb_strtolower($lastName);
    }
}
