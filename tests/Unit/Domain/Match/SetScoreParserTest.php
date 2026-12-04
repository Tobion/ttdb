<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Match;

use App\Domain\Match\InvalidScore;
use App\Domain\Match\SetScoreParser;
use App\Domain\Match\Side;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SetScoreParserTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validInputs(): iterable
    {
        yield 'colon' => ['11:5', '11:5'];
        yield 'away won' => ['9:11', '9:11'];
        yield 'dash' => ['11-5', '11:5'];
        yield 'space' => ['11 5', '11:5'];
        yield 'dot (mobile keyboard)' => ['11.5', '11:5'];
        yield 'comma (mobile keyboard)' => ['11,5', '11:5'];
        yield 'whitespace around' => [' 12 : 10 ', '12:10'];
        yield 'deuce' => ['18:16', '18:16'];
        yield 'shorthand home won' => ['5', '11:5'];
        yield 'shorthand with plus' => ['+5', '11:5'];
        yield 'shorthand away won' => ['-5', '5:11'];
        yield 'shorthand zero' => ['0', '11:0'];
        yield 'shorthand minus zero keeps the sign' => ['-0', '0:11'];
        yield 'shorthand 9 is no deuce' => ['9', '11:9'];
        yield 'shorthand deuce' => ['10', '12:10'];
        yield 'shorthand long deuce away' => ['-13', '13:15'];
    }

    #[Test]
    #[DataProvider('validInputs')]
    public function parses(string $input, string $expected): void
    {
        self::assertSame($expected, (string) SetScoreParser::parse($input));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'too few points' => ['10:8', 'score.set.invalid'];
        yield 'lead of one' => ['11:10', 'score.set.invalid'];
        yield 'deuce lead of three' => ['13:10', 'score.set.invalid'];
        yield 'beyond 11 without deuce' => ['12:5', 'score.set.invalid'];
        yield 'draw' => ['11:11', 'score.set.invalid'];
        yield 'text' => ['elf', 'score.set.unparsable'];
        yield 'empty' => ['', 'score.set.unparsable'];
        yield 'three numbers' => ['11:5:3', 'score.set.unparsable'];
    }

    #[Test]
    #[DataProvider('invalidInputs')]
    public function rejects(string $input, string $messageKey): void
    {
        try {
            SetScoreParser::parse($input);
            self::fail('Expected an invalid score.');
        } catch (InvalidScore $exception) {
            self::assertSame($messageKey, $exception->messageKey);
        }
    }

    #[Test]
    public function knowsWinnerAndPoints(): void
    {
        $set = SetScoreParser::parse('-7');

        self::assertSame(Side::Away, $set->winner);
        self::assertSame(7, $set->points(Side::Home));
        self::assertSame(11, $set->points(Side::Away));
    }
}
