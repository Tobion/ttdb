<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Rating;

use App\Domain\Rating\Elo;
use App\Domain\Rating\EloRangeTable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EloTest extends TestCase
{
    #[Test]
    public function equalRatingsWinHalfOfK(): void
    {
        self::assertEqualsWithDelta(0.5, Elo::expected(1000, 1000), 1e-9);
        self::assertEqualsWithDelta(7.5, Elo::gain(1000, 1000), 1e-9);
    }

    #[Test]
    public function aGapOf200CountsLikeTheSttScale(): void
    {
        // E = 1 / (1 + 10^(-1)) = 0.909…: the favourite gains 1.36, the underdog 13.64
        self::assertEqualsWithDelta(0.909_09, Elo::expected(1200, 1000), 1e-5);
        self::assertEqualsWithDelta(1.3636, Elo::gain(1200, 1000), 1e-4);
        self::assertEqualsWithDelta(13.6364, Elo::gain(1000, 1200), 1e-4);
    }

    #[Test]
    public function rangesFollowTheSttTable(): void
    {
        $table = EloRangeTable::stt();

        self::assertSame(1, $table->classificationOf(0));
        self::assertSame(1, $table->classificationOf(629));
        self::assertSame(2, $table->classificationOf(630));
        self::assertSame(5, $table->classificationOf(929));
        self::assertSame(6, $table->classificationOf(930));
        self::assertSame(22, $table->classificationOf(2500));
        self::assertSame(600, $table->startingElo(1));
        self::assertSame(960, $table->startingElo(6));
        self::assertSame(1, $table->lowest());
        self::assertSame([1050, 1099], $table->range(8));
        self::assertSame([null, 629], $table->range(1));
        self::assertSame([1977, null], $table->range(22));
    }

    #[Test]
    public function aMissingClassificationUsesTheNextLowerStartingElo(): void
    {
        $table = new EloRangeTable([1 => [null, 600], 5 => [860, 895]]);

        self::assertSame(600, $table->startingElo(3));
        self::assertSame(895, $table->startingElo(7));
    }
}
