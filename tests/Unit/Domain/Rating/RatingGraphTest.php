<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Rating;

use App\Domain\Rating\EloRangeTable;
use App\Query\RatingGraph;
use App\Query\RatingPoint;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RatingGraphTest extends TestCase
{
    #[Test]
    public function drawsTheHistoryWithSeasonsAndResets(): void
    {
        $graph = new RatingGraph([
            new RatingPoint(new \DateTimeImmutable('2025-10-01'), '2025/26', 900, 910, 3, 2, false),
            new RatingPoint(new \DateTimeImmutable('2026-10-01'), '2026/27', 910, 905, 3, 1, false),
            new RatingPoint(new \DateTimeImmutable('2026-11-01'), '2026/27', 1075, 1080, 2, 2, true),
        ], EloRangeTable::stt());

        self::assertSame(1080, $graph->current);
        self::assertSame(1080, $graph->highest);
        self::assertSame(905, $graph->lowest);
        self::assertSame(900, $graph->axisMin);
        self::assertSame(1100, $graph->axisMax);
        // first point: before and after; the reset jumps before the day's games
        self::assertCount(5, explode(' ', $graph->polyline()));
        self::assertSame(['2025/26', '2026/27'], array_column($graph->seasons(), 'label'));
        self::assertCount(1, $graph->resets());
        self::assertSame(1075, $graph->resets()[0]['rating']);
        self::assertEqualsWithDelta($graph->right(), $graph->last()['x'], 0.1);
        // 900–1100: C5 (to 929), C6, C7, C8 (from 1050)
        self::assertSame(['5', '6', '7', '8'], array_column($graph->bands(), 'label'));
        self::assertCount(3, $graph->dots());
    }
}
