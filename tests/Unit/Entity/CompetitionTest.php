<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Domain\Competition\CompetitionType;
use App\Entity\Competition;
use App\Entity\Region;
use App\Entity\Season;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CompetitionTest extends TestCase
{
    #[Test]
    public function hasANameAndAShortName(): void
    {
        $seniors = new Competition(self::season(), CompetitionType::League, 'Seniorenmeisterschaft', ' Senioren ');
        self::assertSame('Senioren', $seniors->shortName);

        $seniors->rename('Seniorenmeisterschaft 60+', 'Senioren 60+');
        self::assertSame('Seniorenmeisterschaft 60+', $seniors->name);
        self::assertSame('Senioren 60+', $seniors->shortName);
    }

    #[Test]
    public function aShortNameIsNeverBlank(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Competition(self::season(), CompetitionType::Cup, 'Mannschaftscup', ' ');
    }

    #[Test]
    public function aShortNameIsShort(): void
    {
        $competition = new Competition(self::season(), CompetitionType::Cup, 'Mannschaftscup', 'Cup');

        $this->expectException(\InvalidArgumentException::class);
        $competition->rename('Mannschaftscup', str_repeat('x', 31));
    }

    private static function season(): Season
    {
        return new Season(
            new Region('SFFS Tischtennis Region Zürich', 'Zürich', 'zh'),
            2027,
            new \DateTimeImmutable('2027-08-01'),
            new \DateTimeImmutable('2028-05-31'),
        );
    }
}
