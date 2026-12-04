<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain;

use App\Domain\Player\LicenceNumberAllocator;
use App\Domain\Player\RegistrationConfirmer;
use App\Factory\ClubFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PlayerRegistrationTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    #[Test]
    public function licenceNumbersComeFromSequenceStartingAt5000(): void
    {
        $allocator = self::getContainer()->get(LicenceNumberAllocator::class);
        self::assertInstanceOf(LicenceNumberAllocator::class, $allocator);

        $first = $allocator->next();
        $second = $allocator->next();

        self::assertGreaterThanOrEqual(5000, $first);
        self::assertSame($first + 1, $second);
    }

    #[Test]
    public function confirmationAssignsLicenceNumberOnlyOnce(): void
    {
        self::mockTime('2027-07-01 10:00');
        $confirmer = self::getContainer()->get(RegistrationConfirmer::class);
        self::assertInstanceOf(RegistrationConfirmer::class, $confirmer);
        $player = PlayerFactory::createOne();
        $club = ClubFactory::createOne();

        $first = PlayerRegistrationFactory::createOne([
            'player' => $player,
            'club' => $club,
            'season' => SeasonFactory::new()->forYear(2026),
        ]);
        $confirmer->confirm($first);
        $licenceNumber = $player->licenceNumber;

        $second = PlayerRegistrationFactory::createOne([
            'player' => $player,
            'club' => $club,
            'season' => SeasonFactory::new()->forYear(2027),
        ]);
        $confirmer->confirm($second);
        self::entityManager()->flush();

        self::assertNotNull($licenceNumber);
        self::assertSame($licenceNumber, $player->licenceNumber);
        self::assertTrue($first->confirmed);
        self::assertTrue($second->confirmed);
        self::assertEquals(new \DateTimeImmutable('2027-07-01 10:00'), $second->confirmedAt);
    }

    #[Test]
    public function playerCanOnlyBeRegisteredForOneClubPerSeason(): void
    {
        $player = PlayerFactory::createOne();
        $season = SeasonFactory::createOne();
        PlayerRegistrationFactory::createOne(['player' => $player, 'season' => $season]);

        $this->expectException(UniqueConstraintViolationException::class);

        PlayerRegistrationFactory::createOne(['player' => $player, 'season' => $season]);
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
