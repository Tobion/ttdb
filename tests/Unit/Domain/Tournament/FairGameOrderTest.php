<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Tournament;

use App\Domain\Tournament\FairGameOrder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FairGameOrderTest extends TestCase
{
    /**
     * @return iterable<string, array{list<?string>, list<int>, list<string>, int}> clubs by position, games of the
     *                                                                               same club per pass, last games,
     *                                                                               repeats
     */
    public static function clubsByPosition(): iterable
    {
        yield '2 players' => [['A', 'B'], [0], ['1-2'], 0];
        yield '3 players' => [['A', 'B', 'C'], [0, 0, 0], ['1-2'], 2];
        yield '4 players' => [['A', 'B', 'C', 'D'], [0, 0, 0], ['3-4', '1-2'], 2];
        yield '5 players, nobody twice in a row' => [['A', 'B', 'C', 'D', 'E'], [0, 0, 0, 0, 0], ['3-4', '1-2'], 0];
        yield '6 players' => [['A', 'B', 'C', 'D', 'E', 'F'], [0, 0, 0, 0, 0], ['5-6', '3-4', '1-2'], 0];
        yield 'same club first' => [['A', 'B', 'C', 'D', 'E', 'A'], [1, 0, 0, 0, 0], ['5-6', '3-4', '1-2'], 0];
        yield 'three of a club: one game per pass, the others play alongside' => [
            ['A', 'B', 'A', 'C', 'A', 'D'],
            [1, 1, 1, 0, 0],
            ['5-6', '3-4', '1-2'],
            0,
        ];
        yield 'three of a club in a group of 5' => [['A', 'B', 'A', 'C', 'A'], [1, 1, 1, 0, 0], ['3-4', '1-2'], 1];
        // Club pairs 1–3 and 2–4 in the first pass leave 5–6 for it, so only 1–2 is left for the end.
        yield 'two clubs twice' => [['A', 'B', 'A', 'B', 'E', 'F'], [2, 0, 0, 0, 0], ['1-2'], 0];
        yield 'neighbours of the same club first' => [['A', 'A', 'C', 'D', 'E', 'F'], [1, 0, 0, 0, 0], ['3-4'], 0];
        yield 'all but one of the same club' => [['A', 'A', 'A', 'B', 'A', 'A'], [2, 2, 2, 2, 2], [], 0];
        yield 'without club: not the same club' => [[null, 'B', 'C', null], [0, 0, 0], ['3-4', '1-2'], 2];
        yield '7 players, three of a club' => [
            ['A', 'B', 'A', 'C', 'A', 'D', 'E'],
            [1, 1, 1, 0, 0, 0, 0],
            ['5-6', '3-4', '1-2'],
            0,
        ];
    }

    /**
     * @param list<?string> $clubs
     * @param list<int> $sameClub
     * @param list<string> $last
     */
    #[Test]
    #[DataProvider('clubsByPosition')]
    public function sameClubEarlyNeighboursLast(array $clubs, array $sameClub, array $last, int $repeats): void
    {
        $passes = FairGameOrder::passes($clubs);
        $isSameClub =
            /** @param array{int, int} $pair */
            static fn(array $pair): bool => (
                null !== $clubs[$pair[0] - 1]
                && $clubs[$pair[0] - 1] === $clubs[$pair[1] - 1]
            );

        self::assertSame($sameClub, array_map(static fn(array $pass): int => count(array_filter(
            $pass,
            $isSameClub,
        )), $passes));

        foreach ($passes as $pass) {
            $flags = array_map($isSameClub, $pass);
            self::assertSame(array_values(array_filter($flags)), array_slice($flags, 0, count(array_filter($flags))));
        }

        $games = self::keys(array_merge(...$passes));
        self::assertSame($last, array_slice($games, count($games) - count($last)));
        self::assertSame($repeats, self::repeats(array_merge(...$passes)), 'players with two games in a row');
    }

    #[Test]
    public function everyonePlaysOncePerPass(): void
    {
        for ($count = 2; $count <= 10; ++$count) {
            $clubs = array_map(static fn(int $i): string => 'club' . ($i % 4), range(1, $count));
            $passes = FairGameOrder::passes($clubs);

            self::assertCount($count - 1 + ($count % 2), $passes, $count . ' players');

            foreach ($passes as $pass) {
                self::assertCount(intdiv($count, num2: 2), $pass);
                $players = array_merge(...$pass);
                self::assertSame($players, array_unique($players), 'nobody twice in a pass');
            }

            $games = self::keys(FairGameOrder::pairs($clubs));
            self::assertCount(intdiv($count * ($count - 1), num2: 2), $games);
            self::assertSame($games, array_unique($games));
            self::assertSame(array_merge(...$passes), FairGameOrder::pairs($clubs), 'always the same order');
        }

        self::assertSame([], FairGameOrder::pairs(['A']));
        self::assertSame([], FairGameOrder::pairs([]));
    }

    #[Test]
    public function groupsTooLargeToTryEverySplitStillEndWithTheNeighbours(): void
    {
        $games = self::keys(FairGameOrder::pairs(['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'A']));

        self::assertSame('1-10', $games[0], 'same club first');
        self::assertSame(['9-10', '7-8', '5-6', '3-4', '1-2'], array_slice($games, -5));
    }

    /**
     * @param list<array{int, int}> $pairs
     *
     * @return list<string> lower position first
     */
    private static function keys(array $pairs): array
    {
        return array_map(static fn(array $pair): string => min($pair) . '-' . max($pair), $pairs);
    }

    /**
     * @param list<array{int, int}> $pairs
     */
    private static function repeats(array $pairs): int
    {
        $repeats = 0;

        foreach ($pairs as $index => $pair) {
            $repeats += count(array_intersect($pair, $pairs[$index - 1] ?? []));
        }

        return $repeats;
    }
}
