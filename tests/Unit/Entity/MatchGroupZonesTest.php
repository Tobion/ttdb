<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Domain\Competition\CompetitionType;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use App\Entity\Region;
use App\Entity\Season;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MatchGroupZonesTest extends TestCase
{
    #[Test]
    public function promotionAndRelegationZonesByPosition(): void
    {
        $group = self::group();
        self::assertNull($group->zoneOf(1, 7), 'no zones by default');

        $group->changeZones(2, 1);
        self::assertSame('promotion', $group->zoneOf(1, 7));
        self::assertSame('promotion', $group->zoneOf(2, 7));
        self::assertNull($group->zoneOf(6, 7));
        self::assertSame('relegation', $group->zoneOf(7, 7));
        // Small groups: promotion wins, the zones never overlap
        self::assertSame('promotion', $group->zoneOf(2, 2));

        $this->expectException(\InvalidArgumentException::class);
        $group->changeZones(-1, 0);
    }

    private static function group(): MatchGroup
    {
        $season = new Season(
            self::region(),
            2027,
            new \DateTimeImmutable('2027-08-01'),
            new \DateTimeImmutable('2028-05-31'),
        );

        $league = new Competition($season, CompetitionType::League, 'Mannschaftsmeisterschaft', 'Meisterschaft');

        return new MatchGroup(new Category($league, 'Kategorie B', 2), 'Gruppe B1');
    }

    private static function region(): Region
    {
        return new Region('SFFS Tischtennis Region Zürich', 'Zürich', 'zh');
    }
}
