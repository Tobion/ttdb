<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Tournament;

use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\GroupGame;
use App\Domain\Tournament\GroupRanking;
use App\Domain\Tournament\GroupStanding;
use App\Domain\Tournament\TournamentRule;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GroupRankingTest extends TestCase
{
    #[Test]
    public function mostWinsFirstAndPointsByRank(): void
    {
        // a beats everybody, b beats c and d, c beats d
        $standings = self::rank(['a', 'b', 'c', 'd'], [
            self::game('a', 'b', 3, 0),
            self::game('a', 'c', 3, 1),
            self::game('a', 'd', 3, 2),
            self::game('b', 'c', 3, 0),
            self::game('b', 'd', 3, 0),
            self::game('c', 'd', 3, 1),
        ]);

        self::assertSame(['a' => [1, 6], 'b' => [2, 5], 'c' => [3, 4], 'd' => [4, 3]], self::summary($standings));
    }

    #[Test]
    public function headToHeadDecidesBetweenTwo(): void
    {
        // a and b both win 2: b beat a
        $standings = self::rank(['a', 'b', 'c', 'd'], [
            self::game('a', 'b', 0, 3),
            self::game('a', 'c', 3, 0),
            self::game('a', 'd', 3, 0),
            self::game('b', 'c', 0, 3),
            self::game('b', 'd', 3, 0),
            self::game('c', 'd', 0, 3),
        ]);

        self::assertSame(['b', 'a'], array_slice(array_keys(self::summary($standings)), 0, 2));
    }

    #[Test]
    public function setsAndBallsAmongThreeLevelPlayers(): void
    {
        // a, b, c beat each other once (cycle) and all beat d → 2 wins each.
        $standings = self::rank(['a', 'b', 'c', 'd'], [
            self::game('a', 'b', 3, 2, 50, 48),
            self::game('b', 'c', 3, 0, 33, 20),
            self::game('c', 'a', 3, 1, 44, 40),
            self::game('a', 'd', 3, 0),
            self::game('b', 'd', 3, 0),
            self::game('c', 'd', 3, 0),
        ]);

        // sets among a, b, c: b 5:3, a 4:5, c 3:4 → b, a, c
        self::assertSame(['b' => [1, 6], 'a' => [2, 5], 'c' => [3, 4], 'd' => [4, 3]], self::summary($standings));
        self::assertFalse($standings[0]->tied);
    }

    #[Test]
    public function completelyLevelPlayersShareTheRankForTheLot(): void
    {
        $standings = self::rank(['a', 'b', 'c'], [
            self::game('a', 'b', 3, 1, 40, 30),
            self::game('b', 'c', 3, 1, 40, 30),
            self::game('c', 'a', 3, 1, 40, 30),
        ]);

        self::assertSame([1, 1, 1], array_map(static fn(GroupStanding $s): ?int => $s->rank, $standings));
        self::assertTrue($standings[0]->tied);
    }

    #[Test]
    public function gamesOfAPlayerWhoDidNotPlayTheRoundAreAnnulled(): void
    {
        // d forfeited: its win against a counts for nobody, a still wins the group
        $standings = GroupRanking::rank(
            TournamentRule::SffsRanking,
            [
                'a' => EntryStatus::Played,
                'b' => EntryStatus::Played,
                'c' => EntryStatus::Played,
                'd' => EntryStatus::Forfeited,
            ],
            [
                self::game('a', 'b', 3, 0),
                self::game('a', 'c', 3, 0),
                self::game('b', 'c', 3, 0),
                self::game('d', 'a', 3, 0),
            ],
        );

        self::assertSame(['a' => [1, 6], 'b' => [2, 5], 'c' => [3, 4], 'd' => [null, 0]], self::summary($standings));
        self::assertSame(2, $standings[0]->record->wins, 'the lost game against d does not count');
    }

    #[Test]
    public function pointsGrowWithGroupsLargerThanSix(): void
    {
        self::assertSame(6, TournamentRule::SffsRanking->points(1, 5));
        self::assertSame(2, TournamentRule::SffsRanking->points(5, 5), 'last of 5 gets 2');
        self::assertSame(1, TournamentRule::SffsRanking->points(6, 6));
        self::assertSame(7, TournamentRule::SffsRanking->points(1, 7));
        self::assertSame(1, TournamentRule::SffsRanking->points(7, 7));
        self::assertSame(8, TournamentRule::SffsRanking->points(1, 8));
        self::assertTrue(TournamentRule::SffsRanking->isFinal(4, 4));
        self::assertFalse(TournamentRule::SffsRanking->isFinal(3, 4));
    }

    #[Test]
    public function aGroupOfSevenWithAnExcusedPlayerAwardsPointsLikeAGroupOfSix(): void
    {
        $players = ['a', 'b', 'c', 'd', 'e', 'f'];
        $games = [];

        // a beats everybody, b everybody but a, … (strictly ordered)
        foreach ($players as $i => $home) {
            foreach (array_slice($players, $i + 1) as $away) {
                $games[] = self::game($home, $away, 3, 0);
            }
        }

        $standings = GroupRanking::rank(
            TournamentRule::SffsRanking,
            [...array_fill_keys($players, EntryStatus::Played), 'g' => EntryStatus::Excused],
            $games,
        );

        self::assertSame([6, 5, 4, 3, 2, 1, 0], array_map(static fn(GroupStanding $s): int => $s->points, $standings));
    }

    #[Test]
    public function finalHasNoPointsAndComparesTwoLevelPlayersBySets(): void
    {
        // all level on one win; sets among them: a 5:3, c 3:3, b 3:5
        $standings = GroupRanking::rankFinal([
            'a' => EntryStatus::Played,
            'b' => EntryStatus::Played,
            'c' => EntryStatus::Played,
        ], [
            self::game('a', 'b', 2, 3),
            self::game('a', 'c', 3, 0),
            self::game('c', 'b', 3, 0),
        ]);

        self::assertSame([0, 0, 0], array_map(static fn(GroupStanding $s): int => $s->points, $standings));
        self::assertSame(['a', 'c', 'b'], array_map(static fn(GroupStanding $s): string => $s->entry, $standings));
    }

    /**
     * @param list<string> $entries
     * @param list<GroupGame> $games
     *
     * @return list<GroupStanding>
     */
    private static function rank(array $entries, array $games): array
    {
        return GroupRanking::rank(TournamentRule::SffsRanking, array_fill_keys($entries, EntryStatus::Played), $games);
    }

    private static function game(
        string $home,
        string $away,
        int $homeSets,
        int $awaySets,
        int $homeBalls = 0,
        int $awayBalls = 0,
    ): GroupGame {
        return new GroupGame($home, $away, $homeSets, $awaySets, $homeBalls, $awayBalls);
    }

    /**
     * @param list<GroupStanding> $standings
     *
     * @return array<string, array{?int, int}> entry => [rank, points], in table order
     */
    private static function summary(array $standings): array
    {
        $summary = [];

        foreach ($standings as $standing) {
            $summary[$standing->entry] = [$standing->rank, $standing->points];
        }

        return $summary;
    }
}
