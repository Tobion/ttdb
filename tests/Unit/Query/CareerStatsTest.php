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
    public function noAngstgegnerWithoutEloLostAndOnlyWithTwoSingles(): void
    {
        $anna = new CareerPerson('anna', 'Muster, Anna');
        $ben = new CareerPerson('ben', 'Beispiel, Ben');
        $stats = new CareerStats([
            self::single('2025-10-01', $anna, 3, 0, 800, 800),
            self::single('2025-10-08', $anna, 3, 1, 800, 800),
            self::single('2025-10-15', $ben, 0, 3, 800, 600),
        ]);

        self::assertSame('anna', $stats->favouriteOpponent()['person']->id ?? null);
        self::assertNull($stats->toughestOpponent(), 'Anna gave Elo, Ben only one single');
    }

    #[Test]
    public function countsTheHomeAndAwayMatchesOnce(): void
    {
        $game = static fn(?string $match, bool $away, bool $doubles = false): CareerGame => new CareerGame(
            's',
            new \DateTimeImmutable('2025-10-01'),
            '1',
            $doubles,
            3,
            0,
            [],
            [null],
            null,
            null,
            null,
            matchId: $match,
            away: $away,
        );
        $stats = new CareerStats([
            $game('m1', true),
            $game('m1', true, doubles: true),
            $game('m2', true),
            $game('m3', false),
            $game(null, false),
        ]);

        self::assertSame(2, $stats->teamMatches(away: true), 'm1 (single and doubles) and m2');
        self::assertSame(1, $stats->teamMatches(away: false), 'm3; the tournament game is no team match');
        self::assertCount(2, $stats->teamMatchSingles(away: true));
        self::assertCount(1, $stats->teamMatchSingles(away: false));
        self::assertSame(0, new CareerStats([])->teamMatches(away: true));
    }

    #[Test]
    public function computesTheCareerStats(): void
    {
        $anna = new CareerPerson('anna', 'Muster, Anna');
        $ben = new CareerPerson('ben', 'Beispiel, Ben');
        $carl = new CareerPerson('carl', 'Stark, Carl');
        $stats = new CareerStats([
            // Two losses against a much stronger player cost only 0.15 Elo each.
            self::single('2025-09-01', $carl, 0, 3, 800, 1200),
            self::single('2025-09-08', $carl, 1, 3, 800, 1200),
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

        self::assertSame(11 - 2, count($stats->singles()));
        self::assertSame(1000, $stats->bestWin()?->opponentRating, '+200');
        self::assertSame(600, $stats->worstLoss()?->opponentRating, '−220');
        self::assertSame([2, 1], CareerStats::record($stats->deciding()));
        self::assertSame(3, $stats->longestStreak()['length'] ?? null, 'the last three singles');
        self::assertSame([1, 1], CareerStats::record($stats->doubles()));
        self::assertSame('ben', $stats->partner()['person']->id ?? null);
        self::assertSame('anna', $stats->mostFrequentOpponent()['person']->id ?? null);
        // Elo per opponent: Anna +13.64 +11.40 −2.49 +3.60 = +26.1; Ben −13.90 (loss to a 220 weaker
        // player) +8.15 +3.30 = −2.4 despite 2:1; Carl −0.3 (0:2 against a 400 stronger player).
        self::assertSame('anna', $stats->favouriteOpponent()['person']->id ?? null);
        self::assertEqualsWithDelta(26.1, $stats->favouriteOpponent()['elo'] ?? null, 0.1);
        self::assertSame('ben', $stats->toughestOpponent()['person']->id ?? null);
        self::assertEqualsWithDelta(-2.4, $stats->toughestOpponent()['elo'] ?? null, 0.1);
        // with set scores: 9:11 first (comeback), 11:8 first then 1:1 (no deficit), clean 3:0
        self::assertCount(3, $stats->withSetScores());
        self::assertCount(1, $stats->comebacks());
        self::assertSame('11:8 9:11 12:10 8:11 17:15', $stats->closest()?->setScores());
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
