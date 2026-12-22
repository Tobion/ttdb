<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Embeddable\Address;
use App\Entity\LegacyImportKey;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Team;
use App\Factory\AppUserFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\TeamFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\persist;
use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

/**
 * app:person:merge-captain-duplicates – a person entered twice (same name and e-mail), once for the player and
 * once only as captain (with the contact data): the player moves to the captain's record, the player's record is
 * deleted.
 */
#[ResetDatabase]
final class MergeCaptainDuplicatesCommandTest extends KernelTestCase
{
    private Player $player;
    private Person $playerRecord;
    private Person $captainRecord;
    private Team $team;

    #[\Override]
    protected function setUp(): void
    {
        $this->player = PlayerFactory::new()->withLicenceNumber(4711)->create([
            'person' => PersonFactory::new(['firstName' => 'Anna', 'lastName' => 'Muster'])->withEmail(
                'anna@example.com',
            ),
        ]);
        $this->playerRecord = $this->player->person;
        // Case and surrounding spaces don't matter.
        $this->captainRecord = PersonFactory::new(['firstName' => 'anna ', 'lastName' => 'MUSTER'])->withEmail(
            'anna@example.com',
        )->create();
        $this->team = $this->captainedBy($this->captainRecord);
    }

    #[Test]
    public function aDryRunOnlyListsTheDuplicates(): void
    {
        $tester = self::tester();
        $tester->execute(['--dry-run' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString($this->captainRecord->id->toRfc4122(), $tester->getDisplay());
        self::assertStringContainsString($this->playerRecord->id->toRfc4122(), $tester->getDisplay());
        self::assertStringContainsString('4711', $tester->getDisplay());
        self::assertSame($this->playerRecord->id->toRfc4122(), refresh($this->player)->person->id->toRfc4122());
    }

    #[Test]
    public function changesNothingWithoutConfirmation(): void
    {
        $tester = self::tester();
        $tester->setInputs(['no']);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame($this->playerRecord->id->toRfc4122(), refresh($this->player)->person->id->toRfc4122());
    }

    #[Test]
    public function movesThePlayerAndAllElseToTheCaptainRecord(): void
    {
        $playerRecordId = $this->playerRecord->id;
        $kept = $this->captainRecord;
        // The captain record has the address, the player record only what was entered since.
        flush_after(static function () use ($kept): void {
            $kept->changeAddress(new Address('Bahnhofstrasse 1', '8001', 'Zürich'));
            $kept->changeEmployer(null, null);
        });
        $playerRecord = $this->playerRecord;
        flush_after(static function () use ($playerRecord): void {
            $playerRecord->changeAddress(new Address(null, null, 'Bern'));
            $playerRecord->changeEmployer('Muster AG', null);
        });
        $account = AppUserFactory::createOne(['person' => $playerRecord, 'email' => 'anna@example.com']);
        $otherTeam = $this->captainedBy($playerRecord);
        persist(LegacyImportKey::class, ['key' => 'zh:official:12', 'entityId' => $playerRecordId]);

        $tester = self::tester();
        $tester->setInputs(['yes']);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 duplicates merged.', $tester->getDisplay());
        self::assertSame($kept->id->toRfc4122(), refresh($this->player)->person->id->toRfc4122());
        self::assertSame(4711, $this->player->licenceNumber);
        self::assertNull(repository(Person::class)->find($playerRecordId));
        self::assertSame($kept->id->toRfc4122(), refresh($account)->person->id->toRfc4122());
        self::assertSame($kept->id->toRfc4122(), refresh($this->team)->captain?->id->toRfc4122());
        self::assertSame($kept->id->toRfc4122(), refresh($otherTeam)->captain?->id->toRfc4122());
        $kept = refresh($kept);
        self::assertSame('Zürich', $kept->address->city, 'The captain record\'s data is kept');
        self::assertSame('Muster AG', $kept->company, 'Empty fields are filled from the player record');
        self::assertSame(
            $kept->id->toRfc4122(),
            repository(LegacyImportKey::class)->findOneBy(['key' => 'zh:official:12'])?->entityId->toRfc4122(),
        );
    }

    #[Test]
    public function severalCaptainRecordsAreMergedIntoTheOneWithALoginAccount(): void
    {
        $firstCaptainRecord = $this->captainRecord;
        $secondCaptainRecord = $this->person('Anna', 'Muster', 'anna@example.com');
        $secondTeam = $this->captainedBy($secondCaptainRecord);
        $account = AppUserFactory::createOne(['person' => $secondCaptainRecord, 'email' => 'anna@example.com']);
        $firstCaptainRecordId = $firstCaptainRecord->id;
        $playerRecordId = $this->playerRecord->id;

        $tester = self::tester();
        $tester->setInputs(['yes']);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 duplicates merged.', $tester->getDisplay());
        $kept = $secondCaptainRecord->id->toRfc4122();
        self::assertSame($kept, refresh($this->player)->person->id->toRfc4122());
        self::assertSame($kept, refresh($account)->person->id->toRfc4122());
        self::assertSame($kept, refresh($this->team)->captain?->id->toRfc4122());
        self::assertSame($kept, refresh($secondTeam)->captain?->id->toRfc4122());
        self::assertNull(repository(Person::class)->find($firstCaptainRecordId));
        self::assertNull(repository(Person::class)->find($playerRecordId));
    }

    #[Test]
    public function casesNeedingADecisionAreLeftAlone(): void
    {
        // Both records have a login account.
        $carla = $this->playerOf('Carla', 'Konto', 'carla@example.com');
        AppUserFactory::createOne(['person' => $carla->person, 'email' => 'carla@example.com']);
        $carlaCaptain = $this->person('Carla', 'Konto', 'carla@example.com');
        AppUserFactory::createOne(['person' => $carlaCaptain, 'email' => 'carla@firma.ch']);
        $this->captainedBy($carlaCaptain);
        // Not the same person: another e-mail; and two players of that name are not handled at all.
        $this->captainedBy($this->person('Anna', 'Muster', 'anna@firma.ch'));
        $this->playerOf('Dora', 'Zwilling', null);
        $this->playerOf('Dora', 'Zwilling', null);
        $this->captainedBy($this->person('Dora', 'Zwilling', null));

        $tester = self::tester();
        $tester->setInputs(['yes']);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $display = $tester->getDisplay();
        self::assertStringContainsString('2 records have a login account', $display);
        self::assertStringNotContainsString('Zwilling', $display);
        self::assertStringContainsString('1 duplicates merged.', $display, 'only Anna');
        self::assertSame($carla->person->id->toRfc4122(), refresh($carla)->person->id->toRfc4122());
    }

    private function person(string $firstName, string $lastName, ?string $email): Person
    {
        return PersonFactory::new(['firstName' => $firstName, 'lastName' => $lastName])->withEmail($email)->create();
    }

    private function playerOf(string $firstName, string $lastName, ?string $email): Player
    {
        return PlayerFactory::createOne([
            'person' => PersonFactory::new(['firstName' => $firstName, 'lastName' => $lastName])->withEmail($email),
        ]);
    }

    private function captainedBy(Person $person): Team
    {
        $team = TeamFactory::createOne();
        flush_after(static fn() => $team->changeContact($person, null));

        return $team;
    }

    private static function tester(): CommandTester
    {
        return new CommandTester(new Application(self::bootKernel())->find('app:person:merge-captain-duplicates'));
    }
}
