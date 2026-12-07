<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Tournament;

use App\Domain\Tournament\DrawPlayer;
use App\Domain\Tournament\GameOrder;
use App\Domain\Tournament\GroupDraw;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GroupDrawTest extends TestCase
{
    /**
     * @return iterable<string, array{int, list<int>}>
     */
    public static function sizes(): iterable
    {
        yield '6 players' => [6, [6]];
        yield '7 players' => [7, [4, 3]];
        yield '13 players' => [13, [5, 4, 4]];
        yield '17 players' => [17, [6, 6, 5]];
        yield '18 players' => [18, [6, 6, 6]];
        yield '25 players' => [25, [5, 5, 5, 5, 5]];
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('sizes')]
    public function fewestGroupsOfAtMostSixWithSizesDifferingByOne(int $count, array $expected): void
    {
        $sizes = array_map(count(...), GroupDraw::draw(self::players($count)));
        rsort($sizes);

        self::assertSame($expected, $sizes);
    }

    #[Test]
    public function dealsInAZigZagSoGroupsAreBalanced(): void
    {
        $groups = GroupDraw::draw(self::players(12));

        // strengths 12…1: A gets 1st, 4th, 5th, 8th, 9th, 12th strongest
        self::assertSame(['p12', 'p9', 'p8', 'p5', 'p4', 'p1'], $groups[0]);
        self::assertSame(['p11', 'p10', 'p7', 'p6', 'p3', 'p2'], $groups[1]);
    }

    #[Test]
    public function swapsWithinARowToSeparateClubsAndEarlierOpponents(): void
    {
        // p12 and p9 (same zig-zag group) are of the same club; swapping p9 with p10 (same row) fixes it
        $players = self::players(12);
        $players[2] = new DrawPlayer('p10', 'x', 10);
        $players[3] = new DrawPlayer('p9', 'x', 9);
        $players[0] = new DrawPlayer('p12', 'x', 12, ['p8']);

        $groups = GroupDraw::draw($players);

        foreach ($groups as $group) {
            $drawn = array_values(array_filter($players, static fn(DrawPlayer $p): bool => in_array(
                $p->entry,
                $group,
                strict: true,
            )));
            self::assertLessThanOrEqual(1, GroupDraw::conflicts($drawn), implode(', ', $group));
        }

        self::assertSame([6, 6], array_map(count(...), $groups), 'balance kept');
    }

    #[Test]
    public function gameOrderIsARoundRobinOfThePositions(): void
    {
        foreach ([2, 3, 5, 6, 7] as $count) {
            $pairs = GameOrder::pairs($count);
            $keys = array_map(static fn(array $p): string => min($p) . '-' . max($p), $pairs);

            self::assertCount(intdiv($count * ($count - 1), num2: 2), $pairs, $count . ' players');
            self::assertSame($keys, array_unique($keys));
        }

        self::assertSame([], GameOrder::pairs(1));
    }

    /**
     * @return list<DrawPlayer> p1 (weakest) … pN (strongest), all of different clubs
     */
    private static function players(int $count): array
    {
        return array_map(static fn(int $i): DrawPlayer => new DrawPlayer('p' . $i, 'club' . $i, $i), range($count, 1));
    }
}
