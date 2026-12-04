<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\AppUser;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CreateUserCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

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

    private static function tester(): CommandTester
    {
        return new CommandTester(new Application(self::bootKernel())->find('app:user:create'));
    }
}
