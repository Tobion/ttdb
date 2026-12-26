<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Club\ClubCreator;
use App\Domain\Club\ClubSlugUpdate;
use App\Domain\Venue\VenueCreator;
use App\Domain\Venue\Weekday;
use App\Entity\Club;
use App\Entity\Embeddable\Address;
use App\Entity\Person;
use App\Entity\Region;
use App\Entity\Venue;
use App\Repository\ClubRepository;
use App\Repository\LegacyImportKeyRepository;
use App\Repository\SeasonRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Clubs, their venues (Spiellokale with the clubs' hall slots) and the officials (contacts, captains) of a
 * legacy season (PLAN M16). Lasting records: found again by legacy number on a later season and updated.
 */
final readonly class ClubImport
{
    /** The legacy pseudo-club "Gäste" is not carried over (SPEC §2.1). */
    public const int GUEST_CLUB = 99;

    private const array WEEKDAYS = [
        'Mo' => Weekday::Monday,
        'Di' => Weekday::Tuesday,
        'Mi' => Weekday::Wednesday,
        'Do' => Weekday::Thursday,
        'Fr' => Weekday::Friday,
        'Sa' => Weekday::Saturday,
        'So' => Weekday::Sunday,
    ];

    public function __construct(
        private ClubRepository $clubs,
        private ClubCreator $clubCreator,
        private VenueCreator $venueCreator,
        private LegacyImportKeyRepository $keys,
        private EntityManagerInterface $entityManager,
        private ClubSlugUpdate $slugs,
        private SeasonRepository $seasons,
        private LegacyEmails $emails,
    ) {}

    public function import(SeasonImport $import): void
    {
        foreach ($import->source->rows(LegacyTable::Clubs) as $row) {
            if (self::GUEST_CLUB === $row->int('ClNr')) {
                continue;
            }

            $import->clubs[$row->int('ClNr')] = $this->club($row, $import->season->region);
            $import->report->count('clubs');
        }

        // Slugs are checked against the database: venues and clubs are flushed before they are reused.
        $this->entityManager->flush();
        $newest = $this->isNewest($import);

        if ($newest) {
            $this->slugsOfTheNewestSeason($import);
        }

        $this->venues($import);

        if ($newest) {
            $this->activeVenuesOfTheNewestSeason($import);
        }

        $this->officials($import);
        $this->entityManager->flush();
    }

    /**
     * The newest season of the region imported so far decides what lasts beyond seasons: club slugs and active venues
     * (seasons are imported oldest first, so each one is the newest when imported; an older one imported
     * again later leaves them alone).
     */
    private function isNewest(SeasonImport $import): bool
    {
        // Not findAllNewestFirst(): its list is kept for the request, the import adds seasons.
        $newest = $this->seasons->findOneBy(['region' => $import->season->region], ['startsOn' => 'DESC']);

        return null === $newest || $newest->startsOn <= $import->season->startsOn;
    }

    /**
     * The clubs were created by the oldest season imported, under the names of back then: the slugs follow
     * the newest names (with the teams of all seasons).
     */
    private function slugsOfTheNewestSeason(SeasonImport $import): void
    {
        foreach ($import->clubs as $club) {
            $old = $this->slugs->follow($club);

            if (null !== $old) {
                $import->report->note(sprintf('Club %s: slug %s → %s (renamed).', $club->shortName, $old, $club->slug));
                // The next club's slug is checked against the database.
                $this->entityManager->flush();
            }
        }
    }

    /**
     * The imported venues the newest season's hall slots don't use any more are inactive (no longer offered
     * for teams and matches); those it uses are active again. Venues added in the app are left alone.
     */
    private function activeVenuesOfTheNewestSeason(SeasonImport $import): void
    {
        $used = array_map(static fn(Venue $venue): string => $venue->id->toRfc4122(), $import->venues);
        $inactive = 0;

        foreach ($this->keys->entityIdsWithPrefix($import->key('venue:')) as $id) {
            $venue = $this->entityManager->find(Venue::class, $id);

            if (null === $venue) {
                continue;
            }

            $active = in_array($id->toRfc4122(), $used, strict: true);
            $venue->activate($active);
            $inactive += $active ? 0 : 1;
        }

        if ($inactive > 0) {
            $import->report->count('venues inactive (not used any more)', $inactive);
        }

        $this->entityManager->flush();
    }

    private function club(LegacyRow $row, Region $region): Club
    {
        $club = $this->clubs->findOneBy(['region' => $region, 'legacyId' => $row->int('ClNr')]);

        if (null === $club) {
            $club = $this->clubCreator->create($region, $row->string('ClBez'), $row->string('ClKBez'));
            $club->changeLegacyId($row->int('ClNr'));

            return $club;
        }

        $club->rename($row->string('ClBez'), $row->string('ClKBez'));

        return $club;
    }

    private function venues(SeasonImport $import): void
    {
        $locations = [];

        foreach ($import->source->rows(LegacyTable::Venues) as $row) {
            $locations[$row->int('SlNr')] = $row;
        }

        foreach ($import->source->rows(LegacyTable::HallSlots) as $slot) {
            $club = $import->clubs[$slot->int('HtClNr')] ?? null;
            $location = $locations[$slot->int('HtSlNr')] ?? null;
            $weekday = self::WEEKDAYS[$slot->string('HtTag')] ?? null;

            if (null === $club || null === $location || null === $weekday) {
                $import->report->note(sprintf(
                    'Hall slot %d skipped (club, venue or weekday unknown).',
                    $slot->int('HtNr'),
                ));

                continue;
            }

            $import->venues[$slot->int('HtNr')] = $this->venue($import, $club, $location, $slot, $weekday);
            $import->report->count('venues');
            $this->entityManager->flush();
        }
    }

    private function venue(
        SeasonImport $import,
        Club $club,
        LegacyRow $location,
        LegacyRow $slot,
        Weekday $weekday,
    ): Venue {
        // The same hall can be used by several clubs and on several weekdays: one venue each.
        $key = $import->key(sprintf(
            'venue:%d:%d:%s',
            $slot->int('HtClNr'),
            $slot->int('HtSlNr'),
            $slot->string('HtTag'),
        ));
        $id = $this->keys->entityId($key);
        $venue = null === $id ? null : $this->entityManager->find(Venue::class, $id);
        $opensAt = self::time($slot->string('HtBegin'));
        $start = self::time($slot->string('HtSBegin')) ?? $opensAt ?? new \DateTimeImmutable('20:00');

        if (null === $venue) {
            $venue = $this->venueCreator->create($club, $location->string('SlBez'), $weekday, $start);
            $this->entityManager->flush();
            $this->keys->remember($key, $venue->id);
        }

        $closesAt = self::time($slot->string('HtEnd'));
        $venue->changeSchedule(
            $weekday,
            $start,
            $opensAt,
            null !== $opensAt && null !== $closesAt && $closesAt > $opensAt ? $closesAt : null,
        );
        $venue->changeAddress(
            new Address(
                $location->nullableString('SlStr'),
                $location->int('SlPLZ') > 0 ? (string) $location->int('SlPLZ') : null,
                $location->nullableString('SlOrt'),
            ),
            $location->nullableString('SlTel'),
        );

        return $venue;
    }

    private function officials(SeasonImport $import): void
    {
        foreach ($import->source->rows(LegacyTable::Officials) as $row) {
            if ('' === trim($row->string('Vorname')) || '' === trim($row->string('Name'))) {
                $import->report->note(sprintf('Official %d without name skipped.', $row->int('Nummer')));

                continue;
            }

            $key = $import->key(sprintf('official:%d', $row->int('Nummer')));
            $id = $this->keys->entityId($key);
            $person = null === $id ? null : $this->entityManager->find(Person::class, $id);

            // A number reused for another person: a new person (the key moves to it).
            if (
                null !== $person
                && !LegacyNames::samePerson(
                    $person->firstName,
                    $person->lastName,
                    $row->string('Vorname'),
                    $row->string('Name'),
                )
            ) {
                $import->report->note(sprintf(
                    'Official %d reused for another person: a new person.',
                    $row->int('Nummer'),
                ));
                $person = null;
            }

            if (null === $person) {
                $person = new Person($row->string('Vorname'), $row->string('Name'));
                $this->entityManager->persist($person);
                $this->keys->remember($key, $person->id);
            }

            $email = $row->nullableString('EMail1');
            $person->rename($row->string('Vorname'), $row->string('Name'));
            $person->changeContact(
                $this->emails->claim($import, $person, $email),
                $row->nullableString('MTel'),
                $row->nullableString('GTel'),
                $row->nullableString('PTel'),
            );
            $person->changeEmployer($row->nullableString('Firma'), $row->nullableString('Abteilung'));
            $person->changeAddress(
                new Address(
                    $row->nullableString('Strasse'),
                    $row->int('PLZ') > 0 ? (string) $row->int('PLZ') : null,
                    $row->nullableString('Ort'),
                ),
            );
            $import->officials[$row->int('Nummer')] = $person;

            if (null !== $email) {
                $import->officialEmailHolders[$row->int('Nummer')] = $import->emailHolders[mb_strtolower(trim($email))];
            }

            $import->report->count('officials');
        }
    }

    private static function time(string $value): ?\DateTimeImmutable
    {
        if ('' === $value || '00:00:00' === $value) {
            return null;
        }

        $time = \DateTimeImmutable::createFromFormat('!H:i:s', $value);

        return false === $time ? null : $time;
    }
}
