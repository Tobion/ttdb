<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Standings;

use App\Domain\Standings\MatchSummary;
use App\Domain\Standings\RuleSet;
use App\Domain\Standings\StandingsCalculator;
use App\Domain\Standings\StandingsRow;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StandingsCalculatorTest extends TestCase
{
    #[Test]
    public function sttPointsTable(): void
    {
        self::assertSame(
            [0, 0, 0, 1, 1, 2, 3, 3, 4, 4, 4],
            array_map(RuleSet::Stt->points(...), range(start: 0, end: 10)),
        );
        self::assertSame(7, RuleSet::Firmensport->points(7));
    }

    #[Test]
    public function countsTotalsAndRanksByPoints(): void
    {
        $rows = StandingsCalculator::calculate(
            RuleSet::Firmensport,
            ['A', 'B', 'C'],
            [
                new MatchSummary('A', 'B', 7, 3, 22, 12, 400, 330),
                new MatchSummary('B', 'C', 5, 5, 17, 17, 350, 351),
                new MatchSummary('C', 'A', 4, 6, 15, 20, 380, 390),
            ],
        );

        self::assertSame(['1 A 13', '2 C 9', '3 B 8'], self::summary($rows));
        $a = $rows[0]->totals;
        self::assertSame([2, 2, 0, 0], [$a->played, $a->won, $a->drawn, $a->lost]);
        self::assertSame([13, 7, 42, 27, 790, 710], [
            $a->gamesWon,
            $a->gamesLost,
            $a->setsWon,
            $a->setsLost,
            $a->ballsWon,
            $a->ballsLost,
        ]);
        self::assertSame(1, $rows[1]->totals->drawn);
    }

    #[Test]
    public function firmensportDecidesEqualPointsByMutualMatchesNotOverallDifferences(): void
    {
        // X and Y have 14 points each. X has the better overall set difference (+26 vs +18),
        // but Y won the mutual match 6:4.
        $rows = StandingsCalculator::calculate(
            RuleSet::Firmensport,
            ['X', 'Y', 'Z'],
            [
                new MatchSummary('X', 'Z', 10, 0, 30, 0),
                new MatchSummary('Y', 'X', 6, 4, 19, 15),
                new MatchSummary('Y', 'Z', 8, 2, 24, 10),
            ],
        );

        self::assertSame(['1 Y 14', '2 X 14', '3 Z 2'], self::summary($rows));
        self::assertSame(26, $rows[1]->totals->setDifference);
        self::assertSame(18, $rows[0]->totals->setDifference);
    }

    #[Test]
    public function sttRanksByGameThenSetThenBallDifference(): void
    {
        // P and Q both win 8:2 against R (4 points each) with equal sets; Q has the better ball difference.
        $rows = StandingsCalculator::calculate(
            RuleSet::Stt,
            ['P', 'Q', 'R'],
            [
                new MatchSummary('P', 'R', 8, 2, 25, 10, 300, 200),
                new MatchSummary('Q', 'R', 8, 2, 25, 10, 310, 200),
            ],
        );

        self::assertSame(['1 Q 4', '2 P 4', '3 R 0'], self::summary($rows));
    }

    #[Test]
    public function threeWayTieIsDecidedByMiniTableOnce(): void
    {
        // A, B and C have 12 points each. In the mini-table of their mutual matches A is best (+4 games);
        // B and C are equal on games (-2) and sets (-6). B won the direct match against C, but there is no
        // second comparison of B and C alone: they share rank 3.
        $rows = StandingsCalculator::calculate(
            RuleSet::Firmensport,
            ['A', 'B', 'C', 'D'],
            [
                new MatchSummary('A', 'B', 7, 3, 21, 9),
                new MatchSummary('B', 'C', 6, 4, 18, 12),
                new MatchSummary('C', 'A', 5, 5, 15, 15),
                new MatchSummary('B', 'D', 3, 7, 9, 21),
                new MatchSummary('C', 'D', 3, 7, 9, 21),
            ],
        );

        self::assertSame(['1 D 14', '2 A 12', '3 B 12', '3 C 12'], self::summary($rows));
    }

    #[Test]
    public function teamsEqualOnAllCriteriaShareTheRankInInputOrder(): void
    {
        $rows = StandingsCalculator::calculate(
            RuleSet::Stt,
            ['Beta', 'Alpha', 'Gamma'],
            [
                new MatchSummary('Alpha', 'Beta', 5, 5, 17, 17, 300, 300),
            ],
        );

        self::assertSame(['1 Beta 2', '1 Alpha 2', '3 Gamma 0'], self::summary($rows));
    }

    #[Test]
    public function withdrawnTeamIsPlacedLastEvenWithMorePoints(): void
    {
        $rows = StandingsCalculator::calculate(
            RuleSet::Firmensport,
            ['Alpha', 'Beta', 'Gamma'],
            [
                new MatchSummary('Alpha', 'Beta', 8, 2),
                new MatchSummary('Gamma', 'Beta', 6, 4),
            ],
            withdrawn: ['Alpha'],
        );

        self::assertSame(['1 Gamma 6', '2 Beta 6', '3 Alpha 8'], self::summary($rows));
    }

    /**
     * @param list<StandingsRow> $rows
     *
     * @return list<string> "rank team points"
     */
    private static function summary(array $rows): array
    {
        return array_map(static fn(StandingsRow $row): string => sprintf(
            '%d %s %d',
            $row->rank,
            $row->team,
            $row->totals->points,
        ), $rows);
    }
}
