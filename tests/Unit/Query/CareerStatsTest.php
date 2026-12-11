<?php

declare(strict_types=1);

namespace App\Tests\Unit\Query;

use App\Query\CareerGame;
use App\Query\CareerPerson;
use App\Query\CareerStats;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CareerStatsTest extends TestCase
{
    #[Test]
    public function computesTheCareerStats(): void
    {
        $anna = new CareerPerson('anna', 'Muster, Anna');
        $ben = new CareerPerson('ben', 'Beispiel, Ben');
        $stats = new CareerStats([
            self::single('2025-10-01', $anna, 3, 2, 800, 1000),
            self::single('2025-10-08', $anna, 3, 0, 800, 900),
            self::single('2025-10-15', $ben, 1, 3, 820, 600),
            self::single('2025-10-22', $anna, 2, 3, 810, 950),
            self::single('2025-10-29', $anna, 3, 1, 800, 700, [[9, 11], [11, 5], [11, 9], [11, 2]]),
            self::single('2025-11-05', $ben, 3, 2, 805, 820, [[11, 8], [9, 11], [12, 10], [8, 11], [17, 15]]),
            self::single('2025-11-12', $ben, 3, 0, 810, 700, [[11, 1], [11, 2], [11, 3]]),
            self::doubles('2025-11-12', $ben, true),
            self::doubles('2025-11-19', $ben, false),
        ]);

        self::assertSame(9 - 2, count($stats->singles()));
        self::assertSame(1000, $stats->bestWin()?->opponentRating, '+200');
        self::assertSame(600, $stats->worstLoss()?->opponentRating, '−220');
        self::assertSame([2, 1], CareerStats::record($stats->deciding()));
        self::assertSame(3, $stats->longestStreak()['length'] ?? null, 'the last three singles');
        self::assertSame([1, 1], CareerStats::record($stats->doubles()));
        self::assertSame('ben', $stats->partner()['person']->id ?? null);
        self::assertSame('anna', $stats->mostFrequentOpponent()['person']->id ?? null);
        self::assertSame(3, $stats->favouriteOpponent()['wins'] ?? null);
        self::assertNull($stats->toughestOpponent(), 'nobody beat the player twice');
        // with set scores: 9:11 first (comeback), 11:8 first then 1:1 (no deficit), clean 3:0
        self::assertCount(3, $stats->withSetScores());
        self::assertCount(1, $stats->comebacks());
        self::assertSame('11:8 9:11 12:10 8:11 17:15', $stats->closest()?->setScores());
        $performance = $stats->eloPerformance();
        self::assertNotNull($performance);
        self::assertSame([5, 7], [$performance['wins'], $performance['games']]);
    }

    /**
     * @param list<array{int, int}> $sets
     */
    private static function single(
        string $day,
        CareerPerson $opponent,
        int $own,
        int $other,
        int $ownRating,
        int $opponentRating,
        array $sets = [],
    ): CareerGame {
        return new CareerGame(
            's',
            new \DateTimeImmutable($day),
            $day,
            false,
            $own,
            $other,
            $sets,
            [$opponent],
            null,
            $ownRating,
            $opponentRating,
        );
    }

    private static function doubles(string $day, CareerPerson $partner, bool $won): CareerGame
    {
        return new CareerGame(
            's',
            new \DateTimeImmutable($day),
            $day . '|z',
            true,
            $won ? 3 : 1,
            $won ? 1 : 3,
            [],
            [null, null],
            $partner,
            null,
            null,
        );
    }
}
