<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Match;

use App\Domain\Match\GameResult;
use App\Domain\Match\GameStatus;
use App\Domain\Match\InvalidScore;
use App\Domain\Match\SetScoreParser;
use App\Domain\Match\Side;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GameResultTest extends TestCase
{
    #[Test]
    public function countsSetsAndBalls(): void
    {
        $game = self::game('11:5', '11:3', '11:13', '11:3');

        self::assertSame(GameStatus::Played, $game->status);
        self::assertSame(3, $game->homeSets);
        self::assertSame(1, $game->awaySets);
        self::assertSame(Side::Home, $game->winner());
        self::assertSame(44, $game->ballsOf(Side::Home));
        self::assertSame(24, $game->ballsOf(Side::Away));
    }

    #[Test]
    public function endsAsSoonAsOneSideHasThreeSets(): void
    {
        $this->expectExceptionObject(new InvalidScore('score.game.set_after_end', ['%set%' => 4]));

        self::game('11:5', '11:5', '11:5', '5:11');
    }

    #[Test]
    public function needsThreeWonSets(): void
    {
        $this->expectExceptionObject(new InvalidScore('score.game.incomplete', ['%sets%' => 3]));

        self::game('11:5', '5:11', '11:9', '9:11');
    }

    #[Test]
    public function acceptsSetScoreWithoutBallPoints(): void
    {
        $game = GameResult::fromSetCount(1, 3, setsToWin: 3);

        self::assertSame(Side::Away, $game->winner());
        self::assertSame([], $game->sets);
        self::assertSame(0, $game->ballsOf(Side::Away));
    }

    #[Test]
    public function rejectsImpossibleSetScore(): void
    {
        $this->expectException(InvalidScore::class);

        GameResult::fromSetCount(3, 3, setsToWin: 3);
    }

    #[Test]
    public function walkoverCountsThreeZeroWithoutBalls(): void
    {
        $game = GameResult::walkover(Side::Home, setsToWin: 3);

        self::assertSame(GameStatus::Walkover, $game->status);
        self::assertSame([3, 0], [$game->homeSets, $game->awaySets]);
        self::assertSame(0, $game->ballsOf(Side::Home));
    }

    #[Test]
    public function notPlayedHasNoWinner(): void
    {
        self::assertNull(GameResult::notPlayed()->winner());
    }

    private static function game(string ...$sets): GameResult
    {
        return GameResult::fromSets(array_values(array_map(SetScoreParser::parse(...), $sets)), setsToWin: 3);
    }
}
