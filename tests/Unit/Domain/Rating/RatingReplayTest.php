<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Rating;

use App\Domain\Rating\EloRangeTable;
use App\Domain\Rating\RatingDayResult;
use App\Domain\Rating\RatingReplay;
use App\Domain\Rating\ReplayClassification;
use App\Domain\Rating\ReplayGame;
use App\Domain\Rating\ReplaySeason;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The replay rules of SPEC §2.5.
 */
final class RatingReplayTest extends TestCase
{
    #[Test]
    public function gamesOfADayUseTheRatingsFromTheStartOfTheDay(): void
    {
        $replay = RatingReplay::run(['a' => 1000, 'b' => 1000, 'c' => 1000], [self::season([
            self::game('2026-10-05', 'a', 'b'),
            self::game('2026-10-05', 'a', 'c'),
            self::game('2026-10-05', 'b', 'c'),
        ])]);

        // a beats two players of 1000 – both with 7.5, not 7.5 and then less
        self::assertSame(1015, self::day($replay, 'a', '2026-10-05')->rating);
        self::assertSame(1000, self::day($replay, 'b', '2026-10-05')->rating);
        self::assertSame(985, self::day($replay, 'c', '2026-10-05')->rating);
        self::assertSame(2, self::day($replay, 'a', '2026-10-05')->games);
        self::assertSame(2, self::day($replay, 'a', '2026-10-05')->wins);
        self::assertSame(1000, self::day($replay, 'a', '2026-10-05')->ratingBefore);
    }

    #[Test]
    public function decimalsAreCarriedOnlyTheHistoryIsRounded(): void
    {
        $replay = RatingReplay::run(['fav' => 1200, 'x' => 1000, 'y' => 1000], [self::season([
            self::game('2026-10-05', 'fav', 'x'),
            self::game('2026-10-12', 'fav', 'y'),
        ])]);

        // +1.36 twice = 1202.72 → 1203 (rounding each day would give 1202)
        self::assertSame(1201, self::day($replay, 'fav', '2026-10-05')->rating);
        self::assertSame(1203, self::day($replay, 'fav', '2026-10-12')->rating);
    }

    #[Test]
    public function newPlayersStartWithTheStartingEloOfTheirClassification(): void
    {
        $replay = RatingReplay::run([], [self::season([self::game(
            '2026-10-05',
            'six',
            'unclassified',
        )], [self::classification('c1', 'six', 6, '2026-08-01')])]);

        self::assertSame(960, self::day($replay, 'six', '2026-10-05')->ratingBefore);
        self::assertSame(600, self::day($replay, 'unclassified', '2026-10-05')->ratingBefore);
    }

    #[Test]
    public function aFlaggedClassificationResetsTheRatingOnceFromItsDayOn(): void
    {
        $season = self::season([
            self::game('2026-10-05', 'p', 'q'),
            self::game('2026-11-02', 'p', 'q'),
            self::game('2026-11-09', 'p', 'q'),
        ], [
            self::classification('c1', 'p', 6, '2026-08-01'),
            self::classification('c2', 'q', 6, '2026-08-01'),
            // TK change with reset, valid from a day without games
            self::classification('c3', 'p', 8, '2026-10-20', resetsRating: true),
        ]);
        $replay = RatingReplay::run([], [$season]);

        $reset = self::day($replay, 'p', '2026-10-20');
        self::assertTrue($reset->reset);
        self::assertSame(0, $reset->games);
        self::assertSame(1075, $reset->rating, 'starting Elo of C8');
        self::assertSame(1075, self::day($replay, 'p', '2026-11-02')->ratingBefore);
        self::assertFalse(self::day($replay, 'p', '2026-11-09')->reset, 'only once');

        // the same history on every replay
        self::assertEquals($replay->days, RatingReplay::run([], [$season])->days);
    }

    #[Test]
    public function anUnflaggedClassificationChangeKeepsTheRating(): void
    {
        $replay = RatingReplay::run(['p' => 1000, 'q' => 1000], [self::season([
            self::game('2026-10-05', 'p', 'q'),
            self::game('2026-11-02', 'p', 'q'),
        ], [self::classification('c1', 'p', 12, '2026-10-20')])]);

        self::assertSame(1008, self::day($replay, 'p', '2026-11-02')->ratingBefore);
    }

    #[Test]
    public function ratingsCarryOverToTheNextSeason(): void
    {
        $first = self::season([self::game('2026-10-05', 'p', 'q')], [], 'first', 2026);
        $second = self::season(
            [self::game('2027-10-04', 'p', 'q')],
            [
                // classified differently in the new season: no effect without reset
                self::classification('c1', 'p', 1, '2027-08-01'),
            ],
            'second',
            2027,
        );
        $replay = RatingReplay::run(['p' => 1000, 'q' => 1000], [$first, $second]);

        self::assertEqualsWithDelta(1007.5, $replay->endRatings['first']['p'], 1e-9);
        self::assertSame(1008, self::day($replay, 'p', '2027-10-04')->ratingBefore);
    }

    /**
     * @param list<ReplayGame> $games
     * @param list<ReplayClassification> $classifications
     */
    private static function season(
        array $games,
        array $classifications = [],
        string $id = 's',
        int $year = 2026,
    ): ReplaySeason {
        return new ReplaySeason(
            $id,
            new \DateTimeImmutable(sprintf('%d-08-01', $year)),
            new \DateTimeImmutable(sprintf('%d-05-31', $year + 1)),
            EloRangeTable::stt(),
            $games,
            $classifications,
        );
    }

    private static function game(string $day, string $winner, string $loser): ReplayGame
    {
        return new ReplayGame(new \DateTimeImmutable($day), $winner, $loser);
    }

    private static function classification(
        string $id,
        string $player,
        int $value,
        string $validFrom,
        bool $resetsRating = false,
    ): ReplayClassification {
        return new ReplayClassification(
            $id,
            $player,
            $value,
            new \DateTimeImmutable($validFrom),
            new \DateTimeImmutable($validFrom),
            $resetsRating,
        );
    }

    private static function day(RatingReplay $replay, string $player, string $day): RatingDayResult
    {
        foreach ($replay->days as $result) {
            if ($result->player === $player && $result->day->format('Y-m-d') === $day) {
                return $result;
            }
        }

        self::fail(sprintf('No rating day for %s on %s.', $player, $day));
    }
}
