<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\AppUser;
use App\Entity\Person;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class CreateUserCommandTest extends KernelTestCase
{
    #[Test]
    public function createsTkAccount(): void
    {
        $tester = self::tester();

        $tester->execute([
            'email' => 'TK@Example.com',
            'first-name' => 'Anna',
            'last-name' => 'Muster',
            '--tk' => true,
        ]);

        $tester->assertCommandIsSuccessful();
        $user = AppUserFactory::repository()->findOneBy(['email' => 'tk@example.com']);
        self::assertInstanceOf(AppUser::class, $user);
        self::assertTrue($user->tk);
        self::assertSame('Anna Muster', $user->person->fullName);
    }

    #[Test]
    public function createsClubAdmin(): void
    {
        $club = ClubFactory::createOne(['slug' => 'muster']);
        $tester = self::tester();

        $tester->execute([
            'email' => 'chef@example.com',
            'first-name' => 'Ben',
            'last-name' => 'Chef',
            '--club' => 'muster',
        ]);

        $tester->assertCommandIsSuccessful();
        $user = AppUserFactory::repository()->findOneBy(['email' => 'chef@example.com']);
        self::assertInstanceOf(AppUser::class, $user);
        self::assertTrue($user->isAdminOf($club));
    }

    #[Test]
    public function rejectsDuplicateEmail(): void
    {
        AppUserFactory::createOne(['email' => 'anna@example.com']);
        $tester = self::tester();

        $status = $tester->execute(['email' => 'anna@example.com', 'first-name' => 'Anna', 'last-name' => 'Muster']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('already exists', $tester->getDisplay());
    }

    #[Test]
    public function anExistingPlayerWithTheEmailGetsTheAccount(): void
    {
        $player = PlayerFactory::createOne(['person' => self::personWithEmail('Anna@Example.com')]);
        $tester = self::tester();

        $tester->execute([
            'email' => 'anna@example.com',
            'first-name' => 'Anna',
            'last-name' => 'Muster',
            '--tk' => true,
        ]);

        $tester->assertCommandIsSuccessful();
        $user = AppUserFactory::repository()->findOneBy(['email' => 'anna@example.com']);
        self::assertInstanceOf(AppUser::class, $user);
        self::assertTrue($user->person->id->equals($player->person->id), 'linked to the player profile');
        self::assertStringContainsString('existing person', $tester->getDisplay());
    }

    #[Test]
    public function rejectsTheEmailOfAPersonWithAnotherLogin(): void
    {
        $person = self::personWithEmail('anna@example.com')->create();
        AppUserFactory::createOne(['person' => $person, 'email' => 'anna@firma.ch']);
        $tester = self::tester();

        $status = $tester->execute(['email' => 'anna@example.com', 'first-name' => 'Anna', 'last-name' => 'Muster']);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('anna@firma.ch', $tester->getDisplay());
    }

    private static function personWithEmail(string $email): PersonFactory
    {
        return PersonFactory::new()->afterInstantiate(static fn(Person $person) => $person->changeContact(
            email: $email,
        ));
    }

    private static function tester(): CommandTester
    {
        return new CommandTester(new Application(self::bootKernel())->find('app:user:create'));
    }
}
