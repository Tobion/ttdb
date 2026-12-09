<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Cup;

use App\Domain\Cup\CupProgress;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A bracket of 8 (3 rounds): teams a–h.
 */
final class CupProgressTest extends TestCase
{
    #[Test]
    public function finalAndMatchForThirdPlaceDecideThePlacement(): void
    {
        $matches = [
            self::match(1, 0, 'a', 'b', 3, 1),
            self::match(1, 1, 'c', 'd', 3, 0),
            self::match(2, 0, 'a', 'c', 3, 2),
            self::match(2, 1, 'e', 'f', 1, 3),
            self::match(3, 0, 'a', 'f', 2, 3),
            self::match(3, 1, 'c', 'e', 3, 1),
        ];

        self::assertSame('1.', CupProgress::of('f', $matches)?->badge());
        self::assertSame('2.', CupProgress::of('a', $matches)?->badge());
        self::assertSame('3.', CupProgress::of('c', $matches)?->badge());
        self::assertSame('4.', CupProgress::of('e', $matches)?->badge());
        $out = CupProgress::of('b', $matches);
        self::assertSame('1/4', $out?->badge(), 'lost in the quarter-final');
        self::assertTrue($out->out);
    }

    #[Test]
    public function aCupInProgressShowsTheRoundReached(): void
    {
        $matches = [
            self::match(1, 0, 'a', 'b', 3, 1),
            self::match(1, 1, 'c', 'd'),
            self::match(2, 0, 'a', null),
            self::match(3, 0, null, null),
        ];

        $winner = CupProgress::of('a', $matches);
        self::assertSame('1/2', $winner?->badge(), 'into the semi-final');
        self::assertFalse($winner->out);
        self::assertSame('1/4', CupProgress::of('c', $matches)?->badge(), 'quarter-final still to be played');
        self::assertNull(CupProgress::of('x', $matches), 'not in the bracket');
    }

    #[Test]
    public function finalistsBeforeTheFinalAndSemiFinalLosersBeforeTheMatchForThirdPlace(): void
    {
        $matches = [
            self::match(2, 0, 'a', 'c', 3, 2),
            self::match(2, 1, 'e', 'f', 1, 3),
            self::match(3, 0, 'a', 'f'),
            self::match(3, 1, 'c', 'e'),
        ];

        self::assertSame('Final', CupProgress::of('a', $matches)?->badge());
        $semiFinalLoser = CupProgress::of('c', $matches);
        self::assertSame('1/2', $semiFinalLoser?->badge());
        self::assertTrue($semiFinalLoser->out);
    }

    /**
     * @return array{round: int, slot: int, home: ?string, away: ?string, finished: bool, homeGames: ?int, awayGames: ?int}
     */
    private static function match(
        int $round,
        int $slot,
        ?string $home,
        ?string $away,
        ?int $homeGames = null,
        ?int $awayGames = null,
    ): array {
        return [
            'round' => $round,
            'slot' => $slot,
            'home' => $home,
            'away' => $away,
            'finished' => null !== $homeGames,
            'homeGames' => $homeGames,
            'awayGames' => $awayGames,
        ];
    }
}
