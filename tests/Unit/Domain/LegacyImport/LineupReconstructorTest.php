<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\LegacyImport;

use App\Domain\LegacyImport\LegacyDataProblem;
use App\Domain\LegacyImport\LegacyGame;
use App\Domain\LegacyImport\LegacyTotals;
use App\Domain\LegacyImport\LineupReconstructor;
use App\Domain\LegacyImport\ReconstructedMatch;
use App\Domain\Match\GameResult;
use App\Domain\Match\GameStatus;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Lineups of legacy matches rebuilt from the stored games (only played games were stored). Licence numbers:
 * home 1, 2, 3 – away 11, 12, 13.
 */
final class LineupReconstructorTest extends TestCase
{
    #[Test]
    public function completeLeagueMatchInGameOrder(): void
    {
        $match = LineupReconstructor::reconstruct(MatchFormat::League3v3, [
            self::single(1, 11, 3, 0),
            self::single(2, 12, 1, 3),
            self::single(3, 13, 3, 2),
            self::single(2, 11, 3, 1),
            self::single(1, 13, 0, 3),
            self::single(3, 12, 3, 0),
            self::single(2, 13, 3, 1),
            self::single(3, 11, 2, 3),
            self::single(1, 12, 3, 0),
            self::doubles([1, 2], [11, 12], 3, 2),
        ]);

        self::assertSame(['A' => 1, 'B' => 2, 'C' => 3, 'X' => 11, 'Y' => 12, 'Z' => 13], self::sortedLineup($match));
        self::assertSame(['home' => [1, 2], 'away' => [11, 12]], $match->doubles);
        self::assertSame([7, 3], self::score($match), '6 singles and the doubles won');
        self::assertSame([1, 3], [$match->results[2]->homeSets, $match->results[2]->awaySets]);
        self::assertSame([3, 2], [$match->results[7]->homeSets, $match->results[7]->awaySets], 'doubles is game 7');
    }

    #[Test]
    public function bothTeamsWithTwoPlayersLeaveOneGameUnplayed(): void
    {
        // Like Swiss Re 2 – Swiss Re 1 (2026/27): only A, B and X, Y appeared – 5 stored games, 3:6 in total.
        $match = LineupReconstructor::reconstruct(MatchFormat::League3v3, [
            self::single(1, 11, 0, 3),
            self::single(2, 12, 1, 3),
            self::single(2, 11, 0, 3),
            self::single(1, 12, 3, 2),
            self::doubles([1, 2], [11, 12], 0, 3),
        ]);

        self::assertSame(['A' => 1, 'B' => 2, 'X' => 11, 'Y' => 12], self::sortedLineup($match));
        self::assertSame(GameStatus::NotPlayed, $match->results[3]->status, 'C–Z: both absent');
        self::assertSame(Side::Home, $match->results[5]->winner(), 'A–Z: walkover');
        self::assertSame(GameStatus::Walkover, $match->results[5]->status);
        self::assertSame(Side::Away, $match->results[6]->winner(), 'C–Y: walkover');
        self::assertSame([3, 6], self::score($match), 'only 9 points');
    }

    #[Test]
    public function oneTeamWithTwoPlayersLosesTheGamesOfTheAbsentPosition(): void
    {
        $match = LineupReconstructor::reconstruct(MatchFormat::League3v3, [
            self::single(1, 11, 3, 0),
            self::single(2, 12, 3, 1),
            self::single(2, 11, 3, 0),
            self::single(1, 13, 3, 2),
            self::single(2, 13, 3, 0),
            self::single(1, 12, 3, 1),
            self::doubles([1, 2], [11, 13], 3, 0),
        ]);

        self::assertArrayNotHasKey('C', $match->lineup);
        foreach ([3, 6, 9] as $number) {
            self::assertSame(
                Side::Away,
                $match->results[$number]->winner(),
                sprintf('game %d against absent C', $number),
            );
        }
        self::assertSame([7, 3], self::score($match), 'max. 7:3');
    }

    #[Test]
    public function cupMatchInAnyStorageOrder(): void
    {
        // Cup results were not stored in game order: every player meets every opponent once, so any labelling
        // that fits gives the same results.
        $match = LineupReconstructor::reconstruct(MatchFormat::Cup2v2, [
            self::single(1, 12, 3, 1),
            self::single(2, 11, 0, 3),
            self::doubles([1, 2], [11, 12], 3, 2),
            self::single(1, 11, 3, 0),
            self::single(2, 12, 2, 3),
        ]);

        self::assertCount(4, $match->lineup);
        self::assertSame([3, 2], self::score($match));

        foreach ([[1, 12, 3, 1], [2, 11, 0, 3], [1, 11, 3, 0], [2, 12, 2, 3]] as [$home, $away, $homeSets, $awaySets]) {
            $number = self::singlesNumber(MatchFormat::Cup2v2, $match, $home, $away);
            self::assertSame([$homeSets, $awaySets], [
                $match->results[$number]->homeSets,
                $match->results[$number]->awaySets,
            ]);
        }
    }

    #[Test]
    public function aTeamWithoutTwoPlayersLosesTheDoubles(): void
    {
        $match = LineupReconstructor::reconstruct(MatchFormat::Cup2v2, [
            self::single(1, 11, 3, 0),
            self::single(2, 11, 3, 1),
        ]);

        self::assertSame(Side::Home, $match->results[3]->winner(), 'doubles: away had one player');
        self::assertSame(GameStatus::Walkover, $match->results[3]->status);
    }

    #[Test]
    public function inconsistentDataIsAProblem(): void
    {
        $this->expectException(LegacyDataProblem::class);

        // Four home players in a three-player league team
        LineupReconstructor::reconstruct(MatchFormat::League3v3, [
            self::single(1, 11, 3, 0),
            self::single(2, 12, 3, 0),
            self::single(3, 13, 3, 0),
            self::single(4, 11, 3, 0),
        ]);
    }

    #[Test]
    public function cupMatchEndedOnceDecided(): void
    {
        // All four players present, 0:3 after three games – games 4 and 5 were never played.
        $match = LineupReconstructor::reconstruct(MatchFormat::Cup2v2, [
            self::single(1, 11, 0, 3),
            self::single(2, 12, 1, 3),
            self::doubles([1, 2], [11, 12], 2, 3),
        ]);

        self::assertCount(4, $match->lineup);
        self::assertSame([0, 3], self::score($match));
        self::assertSame([4, 5], $match->missing);
        self::assertSame(GameStatus::NotPlayed, $match->results[4]->status);
        self::assertSame(GameStatus::NotPlayed, $match->results[5]->status);
    }

    #[Test]
    public function missingDoublesBetweenCompleteTeamsWasNotPlayed(): void
    {
        $match = LineupReconstructor::reconstruct(MatchFormat::Cup2v2, [
            self::single(1, 11, 3, 0),
            self::single(2, 12, 3, 0),
            self::single(1, 12, 3, 0),
            self::single(2, 11, 3, 0),
        ]);

        self::assertSame([3], $match->missing);
        self::assertSame(GameStatus::NotPlayed, $match->results[3]->status);
    }

    #[Test]
    public function aSingleMissingGameIsInferredFromTheStoredTotals(): void
    {
        // Away Z absent (3 walkovers for home), doubles played but not stored: stored totals 7:3, sets 21:9.
        $match = LineupReconstructor::reconstruct(
            MatchFormat::League3v3,
            [
                self::single(1, 11, 3, 0),
                self::single(2, 12, 0, 3),
                self::single(3, 12, 0, 3),
                self::single(2, 11, 3, 0),
                self::single(3, 11, 0, 3),
                self::single(1, 12, 3, 0),
            ],
            new LegacyTotals(7, 3, 21, 9),
        );

        self::assertArrayNotHasKey('Z', $match->lineup);
        self::assertSame([], $match->missing);
        self::assertSame([7], $match->inferred);
        self::assertSame([3, 0], [$match->results[7]->homeSets, $match->results[7]->awaySets]);
        self::assertSame([7, 3], self::score($match));
    }

    #[Test]
    public function totalsThatDontDetermineTheGameLeaveItNotPlayed(): void
    {
        $match = LineupReconstructor::reconstruct(
            MatchFormat::Cup2v2,
            [
                self::single(1, 11, 0, 3),
                self::single(2, 12, 1, 3),
                self::doubles([1, 2], [11, 12], 2, 3),
            ],
            new LegacyTotals(0, 3, 3, 9),
        );

        self::assertSame([4, 5], $match->missing, 'two games missing: nothing inferred');
        self::assertSame([], $match->inferred);
    }

    #[Test]
    public function anExactFitDecidesTheAbsentPosition(): void
    {
        // Home C absent (games 3, 6, 9 missing): an exact fit exists, so no game counts as merely "not stored".
        $match = LineupReconstructor::reconstruct(MatchFormat::League3v3, [
            self::single(1, 11, 3, 0),
            self::single(2, 12, 3, 1),
            self::single(2, 11, 3, 0),
            self::single(1, 13, 3, 2),
            self::single(2, 13, 3, 0),
            self::single(1, 12, 3, 1),
            self::doubles([1, 2], [11, 13], 3, 0),
        ]);

        self::assertArrayNotHasKey('C', $match->lineup);
        self::assertSame([], $match->missing);
    }

    #[Test]
    public function aSingleStoredTwiceStandsForTheMissingOne(): void
    {
        // A-X and C-Z stored twice, B-Z and A-Y (games 8 and 10) missing – every copy 3:0, totals 10:0, 30:1.
        $games = [
            self::single(1, 11, 3, 0),
            self::single(2, 12, 3, 0),
            self::single(3, 13, 3, 0),
            self::single(3, 13, 3, 0),
            self::single(2, 11, 3, 0),
            self::single(1, 13, 3, 0),
            self::single(3, 12, 3, 0),
            self::single(3, 11, 3, 1),
            self::single(1, 11, 3, 0),
            self::doubles([1, 2], [11, 12], 3, 0),
        ];
        $match = LineupReconstructor::reconstruct(MatchFormat::League3v3, $games, new LegacyTotals(10, 0, 30, 1));

        self::assertSame(['A' => 1, 'B' => 2, 'C' => 3, 'X' => 11, 'Y' => 12, 'Z' => 13], self::sortedLineup($match));
        self::assertSame([8, 10], $match->repeated);
        self::assertSame([], $match->missing);
        self::assertSame([3, 0], [$match->results[8]->homeSets, $match->results[8]->awaySets]);
        self::assertSame([10, 0], self::score($match));

        // Not if the totals don't confirm it.
        $this->expectException(LegacyDataProblem::class);
        LineupReconstructor::reconstruct(MatchFormat::League3v3, $games, new LegacyTotals(9, 1, 28, 4));
    }

    #[Test]
    public function aSingleStoredTwiceWithDifferentScoresGivesTheMissingGameTheLaterScore(): void
    {
        // Cup: A-Y stored twice (0:3, then 3:1), A-Z (game 4) missing – totals 4:1, sets 12:6.
        $match = LineupReconstructor::reconstruct(
            MatchFormat::Cup2v2,
            [
                self::single(1, 11, 0, 3),
                self::single(2, 12, 3, 1),
                self::single(2, 11, 3, 1),
                self::single(1, 11, 3, 1),
                self::doubles([1, 2], [11, 12], 3, 0),
            ],
            new LegacyTotals(4, 1, 12, 6),
        );

        self::assertSame([4], $match->repeated);
        self::assertSame([0, 3], [$match->results[1]->homeSets, $match->results[1]->awaySets], 'A-Y: first copy');
        self::assertSame([3, 1], [$match->results[4]->homeSets, $match->results[4]->awaySets], 'A-Z: later copy');
        self::assertSame([4, 1], self::score($match));
    }

    #[Test]
    public function aDoublesPlayerWhoPlayedNoSingleKeepsTheDoubles(): void
    {
        // Away 13 played only the doubles (2017/18 cup match 306).
        $match = LineupReconstructor::reconstruct(MatchFormat::Cup2v2, [
            self::single(1, 11, 0, 3),
            self::single(2, 12, 0, 3),
            self::single(1, 12, 0, 3),
            self::single(2, 11, 3, 2),
            self::doubles([1, 2], [11, 13], 0, 3),
        ]);

        self::assertSame(['A' => 1, 'B' => 2, 'Y' => 11, 'Z' => 12], self::sortedLineup($match));
        self::assertSame(['home' => [1, 2], 'away' => [11, 13]], $match->doubles);
        self::assertSame([0, 3], [$match->results[3]->homeSets, $match->results[3]->awaySets]);
        self::assertSame([1, 4], self::score($match));
    }

    #[Test]
    public function invalidSetCountIsAProblem(): void
    {
        $this->expectException(LegacyDataProblem::class);

        LineupReconstructor::reconstruct(MatchFormat::Cup2v2, [
            self::single(1, 11, 0, 0),
            self::single(2, 12, 3, 0),
            self::single(1, 12, 3, 0),
            self::single(2, 11, 3, 0),
            self::doubles([1, 2], [11, 12], 3, 0),
        ]);
    }

    private static function single(int $home, int $away, int $homeSets, int $awaySets): LegacyGame
    {
        return new LegacyGame([$home], [$away], $homeSets, $awaySets);
    }

    /**
     * @param list<int> $home
     * @param list<int> $away
     */
    private static function doubles(array $home, array $away, int $homeSets, int $awaySets): LegacyGame
    {
        return new LegacyGame($home, $away, $homeSets, $awaySets);
    }

    /**
     * @return array{int, int} games won by home and away
     */
    private static function score(ReconstructedMatch $match): array
    {
        $winners = array_map(static fn(GameResult $result): ?Side => $result->winner(), $match->results);

        return [
            count(array_filter($winners, static fn(?Side $side): bool => Side::Home === $side)),
            count(array_filter($winners, static fn(?Side $side): bool => Side::Away === $side)),
        ];
    }

    /**
     * @return array<string, int>
     */
    private static function sortedLineup(ReconstructedMatch $match): array
    {
        $lineup = $match->lineup;
        ksort($lineup);

        return $lineup;
    }

    private static function singlesNumber(MatchFormat $format, ReconstructedMatch $match, int $home, int $away): int
    {
        foreach ($format->games() as $definition) {
            if (
                1 === $definition->type->playersPerSide()
                && ($match->lineup[$definition->homePositions[0]] ?? null) === $home
                && ($match->lineup[$definition->awayPositions[0]] ?? null) === $away
            ) {
                return $definition->number;
            }
        }

        self::fail(sprintf('No game %d–%d.', $home, $away));
    }
}
