<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\AuditLog;
use App\Entity\Embeddable\Address;
use App\Entity\Person;
use App\Factory\AppUserFactory;
use App\Factory\PersonFactory;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The monthly reset of the test instance removes the persons' contact data from the copy of production's
 * database and empties the audit log (its changes contain such data), keeps accounts, and refuses to run
 * anywhere but on the test instance.
 */
#[ResetDatabase]
final class ScrubTestSiteContactDataCommandTest extends KernelTestCase
{
    private Person $person;

    #[Override]
    protected function setUp(): void
    {
        $this->person = PersonFactory::createOne(['firstName' => 'Anna', 'lastName' => 'Muster']);
        $this->person->changeAddress(new Address('Seestrasse 1', '8000', 'Zürich'));
        $this->person->changeContact('anna@example.com', '079 111 22 33', '044 111 22 33', '044 999 88 77');
        $this->entityManager()->flush();
        AppUserFactory::createOne(['person' => $this->person, 'email' => 'anna.login@example.com']);
    }

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        self::setTestSite('0');
    }

    #[Test]
    public function removesContactDataEmptiesTheAuditLogAndKeepsAccounts(): void
    {
        self::setTestSite('1');
        $tester = self::tester();

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('from 1 persons', $tester->getDisplay());
        $this->entityManager()->clear();
        $person = $this->entityManager()->find(Person::class, $this->person->id);
        self::assertInstanceOf(Person::class, $person);
        self::assertSame('Anna Muster', $person->fullName);
        self::assertSame([null, null, null, null], [
            $person->email,
            $person->phoneMobile,
            $person->phoneBusiness,
            $person->phonePrivate,
        ]);
        self::assertSame([null, null, null], [$person->address->street, $person->address->zip, $person->address->city]);
        self::assertSame(
            1,
            AppUserFactory::repository()->count(['email' => 'anna.login@example.com']),
            'accounts stay',
        );

        self::assertSame(0, $this->entityManager()->getRepository(AuditLog::class)->count([]), 'audit log emptied');
    }

    #[Test]
    public function refusesToRunOutsideTheTestInstance(): void
    {
        self::setTestSite('0');
        $tester = self::tester();

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Only on the test instance', $tester->getDisplay());
        $this->entityManager()->clear();
        self::assertSame('anna@example.com', $this->entityManager()->find(Person::class, $this->person->id)?->email);
        self::assertGreaterThan(0, $this->entityManager()->getRepository(AuditLog::class)->count([]));
    }

    private static function tester(): CommandTester
    {
        // A new kernel reads TEST_SITE again.
        self::ensureKernelShutdown();
        $application = new Application(self::bootKernel());

        return new CommandTester($application->find('app:test-site:scrub-contact-data'));
    }

    private static function setTestSite(string $value): void
    {
        $_ENV['TEST_SITE'] = $value;
        $_SERVER['TEST_SITE'] = $value;
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface */
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
