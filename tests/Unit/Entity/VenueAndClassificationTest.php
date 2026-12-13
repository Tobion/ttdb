<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Domain\Venue\Weekday;
use App\Entity\Classification;
use App\Entity\Club;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Region;
use App\Entity\Season;
use App\Entity\Venue;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class VenueAndClassificationTest extends TestCase
{
    #[Test]
    public function venueDefaultsToOneMatchPerEvening(): void
    {
        $venue = self::venue();

        self::assertSame(1, $venue->maxParallelMatches);
        self::assertTrue($venue->active);

        $venue->changeMaxParallelMatches(2);
        self::assertSame(2, $venue->maxParallelMatches);

        $this->expectException(\InvalidArgumentException::class);
        $venue->changeMaxParallelMatches(0);
    }

    #[Test]
    public function hallMustCloseAfterItOpens(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::venue()
            ->changeSchedule(
                Weekday::Tuesday,
                new \DateTimeImmutable('20:00'),
                new \DateTimeImmutable('22:00'),
                new \DateTimeImmutable('19:45'),
            );
    }

    #[Test]
    public function weekdayMapsToIsoNumbers(): void
    {
        self::assertSame(2, Weekday::Tuesday->isoNumber());
        self::assertSame(Weekday::Thursday, Weekday::fromDate(new \DateTimeImmutable('2027-08-19')));
        self::assertSame(Weekday::Sunday, Weekday::fromDate(new \DateTimeImmutable('2027-08-22')));
    }

    #[Test]
    public function classificationMustBeInRange(): void
    {
        $player = new Player(new Person('Anna', 'Muster'));
        $season = new Season(
            self::region(),
            2027,
            new \DateTimeImmutable('2027-08-01'),
            new \DateTimeImmutable('2028-05-31'),
        );
        $now = new \DateTimeImmutable();

        self::assertSame(12, new Classification($player, $season, 12, false, $now, $now)->value);

        $this->expectException(\InvalidArgumentException::class);
        new Classification($player, $season, 0, true, $now, $now);
    }

    private static function venue(): Venue
    {
        return new Venue(
            new Club(self::region(), 'TTC Muster', 'Muster', 'muster'),
            'Schulanlage Buhn',
            'schulanlage-buhn',
            Weekday::Tuesday,
            new \DateTimeImmutable('20:00'),
        );
    }

    private static function region(): Region
    {
        return new Region('SFFS Tischtennis Region Zürich', 'Zürich', 'zh');
    }
}
