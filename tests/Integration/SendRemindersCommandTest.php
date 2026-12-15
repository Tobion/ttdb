<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Functional\Match\MatchFixture;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The daily result reminders (`app:reminders:send`, SPEC §2.2): lists whom it reminded, sends nothing in a dry run
 * and refuses to run on the test instance.
 */
#[ResetDatabase]
final class SendRemindersCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use MailerAssertionsTrait;

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        self::setTestSite('0');
    }

    #[Test]
    public function sendsTheDueRemindersAndListsThem(): void
    {
        new MatchFixture();
        self::mockTime('2027-09-09 09:00');
        $tester = self::tester();

        $tester->execute(['--dry-run' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Resultat fehlt: Heim 1 – Gast 1 vom 07.09.2027', $tester->getDisplay());
        self::assertStringContainsString('1 reminders due (dry run, nothing sent)', $tester->getDisplay());
        self::assertEmailCount(0);

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 reminders sent', $tester->getDisplay());
        self::assertEmailCount(1);

        $tester->execute([]);
        self::assertStringContainsString('No reminders due', $tester->getDisplay());
    }

    #[Test]
    public function refusesToRunOnTheTestSite(): void
    {
        new MatchFixture();
        self::mockTime('2027-09-09 09:00');
        self::setTestSite('1');
        $tester = self::tester();

        $tester->execute([]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertEmailCount(0);
    }

    private static function tester(): CommandTester
    {
        // A new kernel reads TEST_SITE again.
        self::ensureKernelShutdown();
        $application = new Application(self::bootKernel());

        return new CommandTester($application->find('app:reminders:send'));
    }

    private static function setTestSite(string $value): void
    {
        $_ENV['TEST_SITE'] = $value;
        $_SERVER['TEST_SITE'] = $value;
    }
}
