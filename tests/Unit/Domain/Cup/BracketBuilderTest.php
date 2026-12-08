<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Cup;

use App\Domain\Cup\BracketBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BracketBuilderTest extends TestCase
{
    #[Test]
    public function standardSeedOrder(): void
    {
        self::assertSame([1, 2], BracketBuilder::seedOrder(2));
        self::assertSame([1, 4, 3, 2], BracketBuilder::seedOrder(4));
        self::assertSame([1, 8, 5, 4, 3, 6, 7, 2], BracketBuilder::seedOrder(8));
        // Like the old app's cup pages: seed 1 at the top, seed 2 at the bottom.
        self::assertSame([1, 16, 9, 8, 5, 12, 13, 4, 3, 14, 11, 6, 7, 10, 15, 2], BracketBuilder::seedOrder(16));
    }

    /**
     * @return iterable<string, array{int, int, int, list<array{int, ?int}>}>
     */
    public static function brackets(): iterable
    {
        yield '8 teams: no byes' => [8, 8, 3, [[1, 8], [4, 5], [3, 6], [2, 7]]];
        yield '11 teams: byes for seeds 1–5' => [
            11,
            16,
            4,
            [[1, null], [8, 9], [5, null], [4, null], [3, null], [6, 11], [7, 10], [2, null]],
        ];
        yield '14 teams: byes for seeds 1 and 2' => [
            14,
            16,
            4,
            [[1, null], [8, 9], [5, 12], [4, 13], [3, 14], [6, 11], [7, 10], [2, null]],
        ];
        yield '16 teams' => [16, 16, 4, [[1, 16], [8, 9], [5, 12], [4, 13], [3, 14], [6, 11], [7, 10], [2, 15]]];
        yield '5 teams' => [5, 8, 3, [[1, null], [4, 5], [3, null], [2, null]]];
    }

    /**
     * @param list<array{int, ?int}> $firstRound
     */
    #[Test]
    #[DataProvider('brackets')]
    public function sizeRoundsAndFirstRound(int $teams, int $size, int $rounds, array $firstRound): void
    {
        self::assertSame($size, BracketBuilder::size($teams));
        self::assertSame($rounds, BracketBuilder::rounds($teams));
        self::assertSame($firstRound, BracketBuilder::firstRound($teams));

        $byes = count(array_filter($firstRound, static fn(array $pair): bool => null === $pair[1]));
        self::assertSame($size - $teams, $byes, 'One bye per missing team, all for the top seeds');
    }

    #[Test]
    public function winnersAdvanceToHalfTheSlot(): void
    {
        self::assertSame([0, true], BracketBuilder::nextSlot(0));
        self::assertSame([0, false], BracketBuilder::nextSlot(1));
        self::assertSame([3, false], BracketBuilder::nextSlot(7));
    }
}
