<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Match;

use App\Domain\Match\GameInputParser;
use App\Domain\Match\GameStatus;
use App\Domain\Match\InvalidScore;
use App\Domain\Match\Side;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GameInputParserTest extends TestCase
{
    #[Test]
    public function parsesSetsIncludingShorthandAndSkipsEmptyInputs(): void
    {
        $game = GameInputParser::parse(['5', '', '-9', '10', '7'], null, GameInputParser::OUTCOME_PLAYED, 3);

        self::assertSame([3, 1], [$game->homeSets, $game->awaySets]);
        self::assertSame(['11:5', '9:11', '12:10', '11:7'], array_map('strval', $game->sets));
    }

    #[Test]
    public function acceptsSetScoreOnly(): void
    {
        $game = GameInputParser::parse([null, null, null, null, null], ' 1:3 ', GameInputParser::OUTCOME_PLAYED, 3);

        self::assertSame(Side::Away, $game->winner());
        self::assertSame([], $game->sets);
    }

    #[Test]
    public function acceptsOutcomesWithoutPlay(): void
    {
        self::assertSame(
            Side::Away,
            GameInputParser::parse([], null, GameInputParser::OUTCOME_WALKOVER_AWAY, 3)->winner(),
        );
        self::assertSame(
            GameStatus::NotPlayed,
            GameInputParser::parse([], null, GameInputParser::OUTCOME_NOT_PLAYED, 3)->status,
        );
    }

    /**
     * @return iterable<string, array{list<string|null>, string|null, string, string}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'nothing entered' => [[], null, GameInputParser::OUTCOME_PLAYED, 'score.game.missing'];
        yield 'sets and set score' => [
            ['5', '5', '5'],
            '3:0',
            GameInputParser::OUTCOME_PLAYED,
            'score.game.sets_and_set_score',
        ];
        yield 'walkover with sets' => [
            ['5'],
            null,
            GameInputParser::OUTCOME_WALKOVER_HOME,
            'score.game.outcome_with_sets',
        ];
        yield 'incomplete' => [['5', '-5'], null, GameInputParser::OUTCOME_PLAYED, 'score.game.incomplete'];
        yield 'invalid set' => [['11:10', '5', '5'], null, GameInputParser::OUTCOME_PLAYED, 'score.set.invalid'];
        yield 'invalid set score' => [[], '4:1', GameInputParser::OUTCOME_PLAYED, 'score.game.invalid_set_count'];
        yield 'set score text' => [[], 'drei', GameInputParser::OUTCOME_PLAYED, 'score.game.invalid_set_count'];
    }

    /**
     * @param list<string|null> $sets
     */
    #[Test]
    #[DataProvider('invalidInputs')]
    public function rejects(array $sets, ?string $setScore, string $outcome, string $messageKey): void
    {
        try {
            GameInputParser::parse($sets, $setScore, $outcome, 3);
            self::fail('Expected an invalid score.');
        } catch (InvalidScore $exception) {
            self::assertSame($messageKey, $exception->messageKey);
        }
    }
}
