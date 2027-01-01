<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Tournament;

use App\Domain\Tournament\CumulativeStanding;
use App\Domain\Tournament\GroupStanding;
use App\Domain\Tournament\RankingRecord;
use App\Domain\Tournament\TournamentStandings;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TournamentStandingsTest extends TestCase
{
    #[Test]
    public function sumsThePointsAndBreaksTiesBySetsAndBallsOverAllGames(): void
    {
        $standings = TournamentStandings::rank([
            1 => [self::line('a', 1, 6, 10, 2), self::line('c', 2, 5, 6, 6), self::line('b', 3, 4, 8, 4)],
            2 => [self::line('b', 1, 6, 9, 1), self::line('c', 2, 5, 7, 3), self::line('a', 3, 4, 4, 8)],
        ]);

        // all 10 points; sets over both rounds: b 17:5, c 13:9 (1.44), a 14:10 (1.4)
        self::assertSame(['b', 'c', 'a'], array_map(static fn(CumulativeStanding $s): string => $s->entry, $standings));
        self::assertSame([10, 10, 10], array_map(static fn(CumulativeStanding $s): int => $s->points, $standings));
        self::assertSame([1, 2, 3], array_map(static fn(CumulativeStanding $s): int => $s->rank, $standings));
        self::assertSame([1 => 4, 2 => 6], $standings[0]->roundPoints);
    }

    #[Test]
    public function theBestSixQualifyAndLevelPlayersAreMarked(): void
    {
        $round = [];

        foreach (range(1, 8) as $rank) {
            // seventh and sixth level in everything
            $round[] = self::line('p' . $rank, min($rank, 6), max(1, 7 - min($rank, 6)), 5, 5);
        }

        $standings = TournamentStandings::rank([1 => $round]);

        // places 6–8 share rank 6 (level in everything): one of them qualifies by lot
        self::assertSame(
            [1, 2, 3, 4, 5, 6, 6, 6],
            array_map(static fn(CumulativeStanding $s): int => $s->rank, $standings),
        );
        self::assertTrue($standings[5]->tied);
        self::assertFalse($standings[4]->tied);
        self::assertSame(
            [true, true, true, true, true, false, false, false],
            array_map(static fn(CumulativeStanding $s): bool => $s->qualified, $standings),
        );
    }

    #[Test]
    public function annulledRoundsGiveNoPoints(): void
    {
        $standings = TournamentStandings::rank([
            1 => [self::line('a', 1, 6, 9, 0), new GroupStanding('b', new RankingRecord(1, 0, 3, 0), null, 0)],
        ]);

        self::assertSame([1 => null], $standings[1]->roundPoints);
        self::assertSame(0, $standings[1]->record->setsWon, 'annulled games are not counted');
    }

    #[Test]
    public function aRecordHasSetAndBallDifferences(): void
    {
        $record = new RankingRecord(2, 1, 7, 4, 180, 195);

        self::assertSame(3, $record->setDifference());
        self::assertSame(-15, $record->ballDifference());
    }

    private static function line(string $entry, int $rank, int $points, int $setsWon, int $setsLost): GroupStanding
    {
        return new GroupStanding($entry, new RankingRecord(0, 0, $setsWon, $setsLost), $rank, $points);
    }
}
