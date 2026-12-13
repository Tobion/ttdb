<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Rating;

use App\Domain\Rating\EloRangeTable;
use App\Domain\Rating\RatingDayResult;
use App\Domain\Rating\RatingReplay;
use App\Domain\Rating\ReplayClassification;
use App\Domain\Rating\ReplayFreeze;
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
        $replay = self::replay(['a' => 1000, 'b' => 1000, 'c' => 1000], [self::season([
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
        $replay = self::replay(['fav' => 1200, 'x' => 1000, 'y' => 1000], [self::season([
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
        $replay = self::replay([], [self::season([self::game(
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
        $replay = self::replay([], [$season]);

        $reset = self::day($replay, 'p', '2026-10-20');
        self::assertTrue($reset->reset);
        self::assertSame(0, $reset->games);
        self::assertSame(1075, $reset->rating, 'starting Elo of C8');
        self::assertSame(1075, self::day($replay, 'p', '2026-11-02')->ratingBefore);
        self::assertFalse(self::day($replay, 'p', '2026-11-09')->reset, 'only once');

        // the same history on every replay
        self::assertEquals($replay->days, self::replay([], [$season])->days);
    }

    #[Test]
    public function anUnflaggedClassificationChangeKeepsTheRating(): void
    {
        $replay = self::replay(['p' => 1000, 'q' => 1000], [self::season([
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
        $replay = self::replay(['p' => 1000, 'q' => 1000], [$first, $second]);

        self::assertEqualsWithDelta(1007.5, $replay->endRatings['first']['p'], 1e-9);
        self::assertSame(1008, self::day($replay, 'p', '2027-10-04')->ratingBefore);
    }

    #[Test]
    public function seasonsOfSeveralRegionsAreOneTimeline(): void
    {
        // Zürich and Bern overlap; p plays in both, the games count in date order.
        $replay = self::replay(['p' => 1000, 'q' => 1000, 'r' => 1000], [
            self::season([self::game('2026-10-05', 'p', 'q'), self::game('2026-10-19', 'p', 'q')], id: 'zh'),
            self::season([self::game('2026-10-12', 'p', 'r')], id: 'be', startsOn: '09-01', endsOn: '06-30'),
        ]);

        self::assertSame('be', self::day($replay, 'p', '2026-10-12')->season);
        self::assertSame(1008, self::day($replay, 'p', '2026-10-12')->ratingBefore);
        self::assertSame(1015, self::day($replay, 'p', '2026-10-19')->ratingBefore);
        self::assertSame('zh', self::day($replay, 'p', '2026-10-19')->season);
    }

    #[Test]
    public function theClassificationHistoryIsGlobal(): void
    {
        // Classified in Zürich, first game in Bern: the Zürich classification gives the starting Elo.
        $replay = self::replay([], [
            self::season([], [self::classification('c1', 'p', 6, '2026-08-01')], id: 'zh'),
            self::season([self::game('2026-10-12', 'p', 'q')], id: 'be', startsOn: '09-01', endsOn: '06-30'),
        ]);

        self::assertSame(960, self::day($replay, 'p', '2026-10-12')->ratingBefore, 'starting Elo of C6');
    }

    #[Test]
    public function theEndOfASeasonIncludesTheOtherRegionsGamesUpToThen(): void
    {
        $replay = self::replay(['p' => 1000, 'q' => 1000], [
            self::season([self::game('2027-05-10', 'p', 'q')], id: 'zh'),
            self::season(
                [self::game('2027-05-20', 'p', 'q'), self::game('2027-06-15', 'p', 'q')],
                id: 'be',
                endsOn: '06-30',
            ),
        ]);

        // Zürich ends on 31 May: both May games, not the June one.
        self::assertEqualsWithDelta(1014.354, $replay->endRatings['zh']['p'], 0.001);
        self::assertGreaterThan($replay->endRatings['zh']['p'], $replay->endRatings['be']['p']);
    }

    #[Test]
    public function aResetBetweenSeasonsTakesEffectWhenTheNextSeasonStarts(): void
    {
        $replay = self::replay(['p' => 1000, 'q' => 1000], [
            self::season(
                [self::game('2027-10-04', 'p', 'q')],
                [
                    self::classification('c1', 'p', 8, '2027-07-01', resetsRating: true),
                ],
                year: 2027,
            ),
        ]);

        $reset = self::day($replay, 'p', '2027-08-01');
        self::assertTrue($reset->reset);
        self::assertSame(1075, $reset->rating);
    }

    #[Test]
    public function aFrozenResetIsNotRepeatedButOneSetAfterTheFreezeIs(): void
    {
        $freeze = new ReplayFreeze(new \DateTimeImmutable('2027-05-31'), new \DateTimeImmutable('2027-06-10 12:00'));
        $replay = self::replay(
            ['p' => 1000, 'q' => 1000],
            [
                self::season(
                    [self::game('2027-10-04', 'p', 'q')],
                    [
                        // valid and set before the freeze: part of the frozen rating
                        self::classification('old', 'p', 8, '2027-03-01', resetsRating: true),
                        // valid before the freeze but set after it: applied on the first replayed day of a season
                        self::classification('late', 'q', 8, '2027-04-01', resetsRating: true, setAt: '2027-06-20'),
                    ],
                    year: 2027,
                ),
            ],
            $freeze,
        );

        self::assertSame(1000, self::day($replay, 'p', '2027-10-04')->ratingBefore);
        self::assertTrue(self::day($replay, 'q', '2027-08-01')->reset);
        self::assertSame(1075, self::day($replay, 'q', '2027-10-04')->ratingBefore);
    }

    /**
     * @param array<string, int> $ratings
     * @param list<array{ReplaySeason, list<ReplayClassification>}> $seasons with the classifications of their test
     */
    private static function replay(array $ratings, array $seasons, ?ReplayFreeze $freeze = null): RatingReplay
    {
        return RatingReplay::run(
            $ratings,
            array_map(static fn(array $season): ReplaySeason => $season[0], $seasons),
            array_merge(...array_map(static fn(array $season): array => $season[1], $seasons)),
            $freeze,
        );
    }

    /**
     * @param list<ReplayGame> $games
     * @param list<ReplayClassification> $classifications
     *
     * @return array{ReplaySeason, list<ReplayClassification>}
     */
    private static function season(
        array $games,
        array $classifications = [],
        string $id = 's',
        int $year = 2026,
        string $startsOn = '08-01',
        string $endsOn = '05-31',
    ): array {
        return [
            new ReplaySeason(
                $id,
                new \DateTimeImmutable(sprintf('%d-%s', $year, $startsOn)),
                new \DateTimeImmutable(sprintf('%d-%s', $year + 1, $endsOn)),
                EloRangeTable::stt(),
                $games,
            ),
            $classifications,
        ];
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
        ?string $setAt = null,
    ): ReplayClassification {
        return new ReplayClassification(
            $id,
            $player,
            $value,
            new \DateTimeImmutable($validFrom),
            new \DateTimeImmutable($setAt ?? $validFrom),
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
