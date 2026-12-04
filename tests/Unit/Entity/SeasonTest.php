<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Season;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SeasonTest extends TestCase
{
    #[Test]
    public function derivesNameAndSlugFromStartYear(): void
    {
        $season = self::season(2027);

        self::assertSame('2027/28', $season->name);
        self::assertSame('2027-28', $season->slug);
        self::assertFalse($season->current);
        self::assertSame(Season::DEFAULT_SUBSTITUTE_LIMIT, $season->substituteLimit);
    }

    #[Test]
    public function handlesCenturyRollover(): void
    {
        self::assertSame('2099/00', self::season(2099)->name);
    }

    #[Test]
    public function clampsDatesToSeason(): void
    {
        $season = self::season(2027);

        self::assertSame('2027-08-01', $season->clampDate(new \DateTimeImmutable('2026-12-04 15:00'))->format('Y-m-d'));
        self::assertSame('2027-11-03', $season->clampDate(new \DateTimeImmutable('2027-11-03 20:30'))->format('Y-m-d'));
        self::assertSame('2028-05-31', $season->clampDate(new \DateTimeImmutable('2028-09-01'))->format('Y-m-d'));
    }

    #[Test]
    public function mustEndAfterItStarts(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Season(2027, new \DateTimeImmutable('2027-08-01'), new \DateTimeImmutable('2027-08-01'));
    }

    #[Test]
    public function lateRegistrationDeadlineCannotBeBeforeRegularDeadline(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::season(2027)
            ->changeRegistrationDeadlines(new \DateTimeImmutable('2027-06-30'), new \DateTimeImmutable('2027-06-01'));
    }

    #[Test]
    public function managesBlockedDates(): void
    {
        $season = self::season(2027);
        $christmas = $season->addBlockedDate(
            new \DateTimeImmutable('2027-12-20'),
            new \DateTimeImmutable('2028-01-07'),
            'Weihnachtsferien',
        );

        self::assertCount(1, $season->blockedDates);
        self::assertTrue($christmas->contains(new \DateTimeImmutable('2027-12-20 20:00')));
        self::assertTrue($christmas->contains(new \DateTimeImmutable('2028-01-07')));
        self::assertFalse($christmas->contains(new \DateTimeImmutable('2028-01-08')));

        $season->removeBlockedDate($christmas);
        self::assertCount(0, $season->blockedDates);
    }

    #[Test]
    public function blockedPeriodCannotEndBeforeItStarts(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::season(2027)
            ->addBlockedDate(new \DateTimeImmutable('2027-12-20'), new \DateTimeImmutable('2027-12-19'), 'Falsch');
    }

    private static function season(int $startYear): Season
    {
        return new Season(
            $startYear,
            new \DateTimeImmutable(sprintf('%d-08-01', $startYear)),
            new \DateTimeImmutable(sprintf('%d-05-31', $startYear + 1)),
        );
    }
}
