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
     * @return iterable<string, array{list<?string>, list<string>, list<string>, int}> clubs by position, first
     *                                                                                  games, last games, repeats
     */
    public static function clubsByPosition(): iterable
    {
        yield '2 players' => [['A', 'B'], [], ['1-2'], 0];
        yield '3 players' => [['A', 'B', 'C'], ['1-3'], ['1-2'], 2];
        yield '4 players' => [['A', 'B', 'C', 'D'], ['1-4', '2-3'], ['3-4', '1-2'], 2];
        yield '5 players, nobody twice in a row' => [['A', 'B', 'C', 'D', 'E'], ['1-5'], ['3-4', '1-2'], 0];
        yield '6 players' => [['A', 'B', 'C', 'D', 'E', 'F'], ['1-6', '2-5'], ['5-6', '3-4', '1-2'], 0];
        yield 'same club first' => [['A', 'B', 'C', 'D', 'E', 'A'], ['1-6'], ['5-6', '3-4', '1-2'], 0];
        yield 'two clubs twice' => [['A', 'B', 'A', 'B', 'E', 'F'], ['1-3', '2-4'], ['5-6', '3-4', '1-2'], 0];
        yield 'neighbours of the same club first' => [['A', 'A', 'C', 'D', 'E', 'F'], ['1-2'], ['5-6', '3-4'], 0];
        yield 'all but one of the same club' => [['A', 'A', 'A', 'B', 'A', 'A'], [], [], 4];
        yield 'without club: not the same club' => [[null, 'B', 'C', null], ['1-4', '2-3'], ['3-4', '1-2'], 2];
    }

    /**
     * @param list<?string> $clubs
     * @param list<string> $first
     * @param list<string> $last
     */
    #[Test]
    #[DataProvider('clubsByPosition')]
    public function sameClubFirstNeighboursLast(array $clubs, array $first, array $last, int $repeats): void
    {
        $pairs = FairGameOrder::pairs($clubs);
        $games = self::keys($pairs);

        self::assertSame($first, array_slice($games, offset: 0, length: count($first)));
        self::assertSame($last, array_slice($games, count($games) - count($last)));
        self::assertSame($repeats, self::repeats($pairs), 'players with two games in a row');
    }

    #[Test]
    public function largeGroupsGiveUpTheSearchForTheBestOrder(): void
    {
        $clubs = ['A', 'A', 'A', 'B', 'A', 'A', 'A', 'A'];
        $pairs = FairGameOrder::pairs($clubs);

        self::assertCount(28, array_unique(self::keys($pairs)));
        self::assertSame($pairs, FairGameOrder::pairs($clubs), 'always the same order');
        self::assertNotContains(4, array_merge(...array_slice($pairs, offset: 0, length: 21)), 'same club first');
    }

    #[Test]
    public function everyonePlaysEveryoneOnce(): void
    {
        for ($count = 2; $count <= 10; ++$count) {
            $games = self::keys(FairGameOrder::pairs(array_map(
                static fn(int $i): string => 'club' . ($i % 4),
                range(1, $count),
            )));

            self::assertCount(intdiv($count * ($count - 1), num2: 2), $games, $count . ' players');
            self::assertSame($games, array_unique($games));
        }

        self::assertSame([], FairGameOrder::pairs(['A']));
        self::assertSame([], FairGameOrder::pairs([]));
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
