<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Player\LicenceNumberAllocator;
use App\Entity\Classification;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Repository\LegacyImportKeyRepository;
use App\Repository\PlayerRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Players of a legacy season (PLAN M16): the player table is cumulative over the seasons; players are found
 * again by licence number (remembered per region, SPEC §2.9). Licence numbers are national, but each region's old
 * app numbered on its own: a number that belongs to another person of another region gets a new number from the
 * sequence (a person playing in both regions under the same number stays one player). Registered players (DelFlag = 0) get a confirmed registration with their club and
 * the season's classification (SFSClass). A new player's person is the official of the same club and name if
 * there is one (contacts and captains are often players), otherwise a new person.
 */
final readonly class PlayerImport
{
    public function __construct(
        private PlayerRepository $players,
        private LegacyImportKeyRepository $keys,
        private LicenceNumberAllocator $licenceNumbers,
        private LegacyEmails $emails,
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

            $player = $this->player($import, $row, $officials);
            $this->keys->remember($import->key(sprintf('player:%d', $licence)), $player->id);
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
                    new Classification($player, $row->int('SFSClass'), false, $start, $start),
                );
                $import->report->count('classifications');
            }
        }

        $this->entityManager->flush();
    }

    /**
     * @param array<string, Person> $officials
     */
    private function player(SeasonImport $import, LegacyRow $row, array &$officials): Player
    {
        $licence = $row->int('LizNr');
        $keyed = $this->keys->entityId($import->key(sprintf('player:%d', $licence)));
        $player = null === $keyed ? null : $this->players->find($keyed);
        $player ??= $this->players->findOneByLicenceNumber($licence);

        if (null !== $player && !self::samePerson($player, $row)) {
            // Not imported for this region yet: another region's player has that number (a new one follows).
            if (null === $keyed) {
                $import->report->note(sprintf(
                    'Licence %d belongs to a player of another region: a new number.',
                    $licence,
                ));
            }

            if (null !== $keyed) {
                $this->releaseReusedNumber($import, $player, $licence);
            }

            $player = null;
        }

        if (null === $player) {
            $player = new Player($this->person($row, $officials, $import->report));
            $player->assignLicenceNumber(
                null === $this->players->findOneByLicenceNumber($licence) ? $licence : $this->licenceNumbers->next(),
            );
            $this->entityManager->persist($player);
        }

        $person = $player->person;
        $person->rename($row->string('Vorname'), $row->string('Name'));

        if (null === $person->email && null !== $row->nullableString('EMail')) {
            $person->changeContact(
                $this->emails->claim($import, $person, $row->nullableString('EMail')),
                $person->phoneMobile,
                $person->phoneBusiness,
                $person->phonePrivate,
            );
        }

        return $player;
    }

    /**
     * A licence number reused for another person in the region: the earlier player keeps the games, without the
     * number (a player renumbered before keeps the new one).
     */
    private function releaseReusedNumber(SeasonImport $import, Player $player, int $licence): void
    {
        if ($player->licenceNumber !== $licence) {
            return;
        }

        $player->releaseLicenceNumber();
        $this->entityManager->flush();
        $import->report->note(sprintf('Licence %d reused for another person: a new player.', $licence));
    }

    /**
     * A new player's person: the official of the same club and name if there is one, else a new person.
     *
     * @param array<string, Person> $officials
     */
    private function person(LegacyRow $row, array &$officials, ImportReport $report): Person
    {
        $key = self::nameKey($row->int('ClubNr'), $row->string('Vorname'), $row->string('Name'));
        $person = $officials[$key] ?? null;
        // An official is the person of at most one player (and may already be one with another licence).
        unset($officials[$key]);

        if (null !== $person && null !== $this->players->findOneBy(['person' => $person])) {
            $report->note(sprintf(
                'Licence %d: the official of that name is another player already.',
                $row->int('LizNr'),
            ));
            $person = null;
        }

        $person ??= new Person($row->string('Vorname'), $row->string('Name'));
        $this->entityManager->persist($person);

        return $person;
    }

    private static function samePerson(Player $player, LegacyRow $row): bool
    {
        return LegacyNames::samePerson(
            $player->person->firstName,
            $player->person->lastName,
            $row->string('Vorname'),
            $row->string('Name'),
        );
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
