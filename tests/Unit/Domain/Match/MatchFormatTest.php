<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Match;

use App\Domain\Match\GameDefinition;
use App\Domain\Match\GameType;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MatchFormatTest extends TestCase
{
    #[Test]
    public function leagueFollowsWr14(): void
    {
        $games = MatchFormat::League3v3->games();

        self::assertSame(
            ['A-X', 'B-Y', 'C-Z', 'B-X', 'A-Z', 'C-Y', 'Doppel', 'B-Z', 'C-X', 'A-Y'],
            array_map(static fn(GameDefinition $game): string => $game->label, $games),
        );
        self::assertSame(GameType::Double, $games[6]->type);
        self::assertTrue($games[6]->hasFreePlayerChoice(), 'League doubles players are chosen freely.');
        self::assertSame(['B'], $games[3]->homePositions);
        self::assertSame(['X'], $games[3]->awayPositions);
        self::assertSame(10, MatchFormat::League3v3->maxGamesWon());
        self::assertSame(['X', 'Y', 'Z'], MatchFormat::League3v3->positions(Side::Away));
    }

    #[Test]
    public function cupFollowsWr22(): void
    {
        $games = MatchFormat::Cup2v2->games();

        self::assertSame(
            ['A-Y', 'B-Z', 'Doppel', 'A-Z', 'B-Y'],
            array_map(static fn(GameDefinition $game): string => $game->label, $games),
        );
        self::assertSame(['A', 'B'], $games[2]->homePositions, 'Cup doubles is formed by the two players.');
        self::assertSame(['Y', 'Z'], $games[2]->awayPositions);
        self::assertFalse($games[2]->hasFreePlayerChoice());
        self::assertSame(5, $games[4]->number);
    }
}
