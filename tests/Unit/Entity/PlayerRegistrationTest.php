<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Domain\Player\RegistrationStatus;
use App\Entity\Club;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Region;
use App\Entity\Season;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PlayerRegistrationTest extends TestCase
{
    #[Test]
    public function startsPending(): void
    {
        $registration = self::registration(new Player(new Person('Anna', 'Muster')));

        self::assertSame(RegistrationStatus::Pending, $registration->status);
        self::assertFalse($registration->confirmed);
        self::assertNull($registration->confirmedAt);
    }

    #[Test]
    public function confirmationRequiresLicenceNumber(): void
    {
        $registration = self::registration(new Player(new Person('Anna', 'Muster')));

        $this->expectException(\LogicException::class);

        $registration->markConfirmed(new \DateTimeImmutable(), null);
    }

    #[Test]
    public function confirmsOnce(): void
    {
        $player = new Player(new Person('Anna', 'Muster'));
        $player->assignLicenceNumber(5000);
        $registration = self::registration($player);
        $at = new \DateTimeImmutable('2027-07-01 10:00');

        $registration->markConfirmed($at, null);

        self::assertTrue($registration->confirmed);
        self::assertSame($at, $registration->confirmedAt);

        $this->expectException(\LogicException::class);
        $registration->markConfirmed($at, null);
    }

    #[Test]
    public function licenceNumberCannotBeReassigned(): void
    {
        $player = new Player(new Person('Anna', 'Muster'));
        $player->assignLicenceNumber(5000);

        $this->expectException(\LogicException::class);

        $player->assignLicenceNumber(5001);
    }

    private static function registration(Player $player): PlayerRegistration
    {
        return new PlayerRegistration(
            $player,
            new Season(
                self::region(),
                2027,
                new \DateTimeImmutable('2027-08-01'),
                new \DateTimeImmutable('2028-05-31'),
            ),
            new Club(self::region(), 'TTC Muster', 'Muster', 'muster'),
            new \DateTimeImmutable('2027-06-15'),
        );
    }

    private static function region(): Region
    {
        return new Region('SFFS Tischtennis Region Zürich', 'Zürich', 'zh');
    }
}
