<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain;

use App\Domain\Audit\AuditAction;
use App\Entity\AuditLog;
use App\Entity\Club;
use App\Factory\ClubFactory;
use App\Factory\VenueFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class AuditLogTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    #[Test]
    public function recordsCreation(): void
    {
        self::mockTime('2027-07-01 10:00');

        $club = ClubFactory::createOne(['name' => 'TTC Muster', 'shortName' => 'Muster', 'slug' => 'muster']);

        $logs = self::logsFor(Club::class, $club->id);
        self::assertCount(1, $logs);
        self::assertSame(AuditAction::Create, $logs[0]->action);
        self::assertSame('muster', $logs[0]->changes['slug']);
        self::assertSame('TTC Muster', $logs[0]->changes['name']);
        self::assertArrayNotHasKey('id', $logs[0]->changes);
        self::assertNull($logs[0]->actorId);
        self::assertEquals(new \DateTimeImmutable('2027-07-01 10:00'), $logs[0]->occurredAt);
    }

    #[Test]
    public function recordsUpdatesWithOldAndNewValues(): void
    {
        $club = ClubFactory::createOne(['name' => 'TTC Alt', 'shortName' => 'Alt']);

        $club->rename('TTC Neu', 'Neu');
        self::entityManager()->flush();

        $logs = self::logsFor(Club::class, $club->id);
        self::assertCount(2, $logs);
        self::assertSame(AuditAction::Update, $logs[1]->action);
        self::assertSame(['name' => ['TTC Alt', 'TTC Neu'], 'shortName' => ['Alt', 'Neu']], $logs[1]->changes);
    }

    #[Test]
    public function storesRelationsByIdAndEnumsByValue(): void
    {
        $venue = VenueFactory::createOne();

        $changes = self::logsFor($venue::class, $venue->id)[0]->changes;
        self::assertSame($venue->club->id->toRfc4122(), $changes['club']);
        self::assertSame($venue->weekday->value, $changes['weekday']);
    }

    #[Test]
    public function recordsDeletion(): void
    {
        $venue = VenueFactory::createOne();
        $id = $venue->id;

        self::entityManager()->remove($venue);
        self::entityManager()->flush();

        $logs = self::logsFor($venue::class, $id);
        self::assertSame(AuditAction::Delete, $logs[1]->action);
        self::assertSame([], $logs[1]->changes);
    }

    /**
     * @return list<AuditLog>
     */
    private static function logsFor(string $entityClass, Uuid $entityId): array
    {
        return self::entityManager()
            ->getRepository(AuditLog::class)
            ->findBy(['entityClass' => $entityClass, 'entityId' => $entityId], ['occurredAt' => 'ASC', 'id' => 'ASC']);
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
