<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Person;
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
use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

/**
 * app:person:merge-captain-duplicates – a person entered twice (same name and e-mail), once as player and once
 * only as captain: the player's person becomes captain, the duplicate is deleted.
 */
#[ResetDatabase]
final class MergeCaptainDuplicatesCommandTest extends KernelTestCase
{
    private Person $player;
    private Person $duplicate;
    private Team $team;

    #[\Override]
    protected function setUp(): void
    {
        $this->player = PlayerFactory::createOne([
            'person' => PersonFactory::new(['firstName' => 'Anna', 'lastName' => 'Muster'])->withEmail(
                'anna@example.com',
            ),
        ])->person;
        // Case and surrounding spaces don't matter.
        $this->duplicate = PersonFactory::new([
            'firstName' => 'anna ',
            'lastName' => 'MUSTER',
        ])->withEmail('Anna@Example.com')->create();
        $this->team = $this->captainedBy($this->duplicate);
    }

    #[Test]
    public function aDryRunOnlyListsTheDuplicates(): void
    {
        $tester = self::tester();
        $tester->execute(['--dry-run' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString($this->duplicate->id->toRfc4122(), $tester->getDisplay());
        self::assertStringContainsString($this->team->name, $tester->getDisplay());
        self::assertSame($this->duplicate->id->toRfc4122(), refresh($this->team)->captain?->id->toRfc4122());
    }

    #[Test]
    public function changesNothingWithoutConfirmation(): void
    {
        $tester = self::tester();
        $tester->setInputs(['no']);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame($this->duplicate->id->toRfc4122(), refresh($this->team)->captain?->id->toRfc4122());
    }

    #[Test]
    public function replacesTheCaptainAndDeletesTheDuplicate(): void
    {
        $duplicateId = $this->duplicate->id;
        // A duplicate with a login account: the captain is replaced, the person stays.
        $withAccount = AppUserFactory::createOne([
            'person' => PersonFactory::new(['firstName' => 'Ben', 'lastName' => 'Chef'])->withEmail('ben@example.com'),
            'email' => 'ben@example.com',
        ])->person;
        $benPlayer = PlayerFactory::createOne([
            'person' => PersonFactory::new(['firstName' => 'Ben', 'lastName' => 'Chef'])->withEmail('ben@example.com'),
        ])->person;
        $benTeam = $this->captainedBy($withAccount);
        // Not the same: another e-mail, or two players of that name (nothing to decide automatically).
        $other = PersonFactory::new(['firstName' => 'Anna', 'lastName' => 'Muster'])->withEmail(
            'anna@firma.ch',
        )->create();
        $otherTeam = $this->captainedBy($other);
        $twin = PersonFactory::new(['firstName' => 'Carla', 'lastName' => 'Zwilling'])->withEmail(null)->create();
        PlayerFactory::createOne([
            'person' => PersonFactory::new(['firstName' => 'Carla', 'lastName' => 'Zwilling'])->withEmail(null),
        ]);
        PlayerFactory::createOne([
            'person' => PersonFactory::new(['firstName' => 'Carla', 'lastName' => 'Zwilling'])->withEmail(null),
        ]);
        $twinTeam = $this->captainedBy($twin);

        $tester = self::tester();
        $tester->setInputs(['yes']);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame($this->player->id->toRfc4122(), refresh($this->team)->captain?->id->toRfc4122());
        self::assertNull(repository(Person::class)->find($duplicateId));
        self::assertSame($benPlayer->id->toRfc4122(), refresh($benTeam)->captain?->id->toRfc4122());
        self::assertNotNull(repository(Person::class)->find($withAccount->id), 'kept: it has a login account');
        self::assertStringContainsString('2 captain duplicates replaced, 1 deleted.', $tester->getDisplay());
        self::assertSame($other->id->toRfc4122(), refresh($otherTeam)->captain?->id->toRfc4122());
        self::assertSame($twin->id->toRfc4122(), refresh($twinTeam)->captain?->id->toRfc4122());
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
