<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Scoresheet;

use App\Domain\Match\Side;
use App\Domain\Scoresheet\GameReading;
use App\Domain\Scoresheet\GroupSheetContext;
use App\Domain\Scoresheet\GroupSheetPrompt;
use App\Domain\Scoresheet\GroupSheetReadingParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Prompt and answer parser for the sheets of tournament groups.
 */
final class GroupSheetTest extends TestCase
{
    #[Test]
    public function contextListsTheGamesInTheOrderOfTheSheet(): void
    {
        $text = GroupSheetPrompt::context(
            new GroupSheetContext(
                'Kategorie 2',
                '1. Runde',
                'Gruppe 3',
                new \DateTimeImmutable('2027-09-20 19:30'),
                [1 => 'Anna Muster', 2 => 'Beat Beispiel', 3 => 'Carla Test'],
                [[3, 1], [2, 3], [1, 2]],
            ),
        );

        self::assertStringContainsString('- Group: Gruppe 3', $text);
        self::assertStringContainsString('Scheduled date: 20.09.2027', $text);
        self::assertStringContainsString("2. Beat Beispiel\n3. Carla Test", $text);
        self::assertStringContainsString(
            "1. Carla Test (3) – Anna Muster (1)\n2. Beat Beispiel (2) – Carla Test (3)",
            $text,
        );
    }

    #[Test]
    public function parsesGamesWinnersAndTotals(): void
    {
        $reading = GroupSheetReadingParser::parse(
            [
                'sheet' => ['category' => 'Kategorie 2', 'round' => '1. Runde', 'group' => ' Gruppe 3 ', 'date' => ''],
                'games' => [
                    [
                        'row' => 2,
                        'sets' => ['11:9', '8:11', '11:4', '11:6'],
                        'set_score' => '',
                        'outcome' => 'played',
                        'certain' => true,
                        'winner' => 'a',
                    ],
                    [
                        'row' => 3,
                        'sets' => [],
                        'set_score' => '',
                        'outcome' => 'walkover_away',
                        'certain' => false,
                        'winner' => 'none',
                    ],
                    ['row' => 2, 'sets' => ['0:11'], 'outcome' => 'played', 'winner' => 'b'],
                    ['row' => 4, 'sets' => [], 'outcome' => 'played', 'winner' => 'unknown'],
                    ['row' => 'x'],
                    'nonsense',
                ],
                'players' => [['position' => 1, 'wins' => '2', 'sets' => '6:3'], ['position' => 0, 'wins' => '9']],
            ],
            'claude-sonnet-5-5',
            100,
            50,
        );

        self::assertSame([2, 3, 4], array_keys($reading->games), 'The first entry per row, invalid ones dropped');
        self::assertSame(['11:9', '8:11', '11:4', '11:6'], $reading->games[2]->sets);
        self::assertTrue($reading->games[2]->certain);
        self::assertSame(GameReading::WALKOVER_AWAY, $reading->games[3]->outcome);
        self::assertSame([2 => Side::Home, 4 => null], $reading->winners, 'Row 3: nothing written');
        self::assertSame([1 => ['wins' => '2', 'sets' => '6:3']], $reading->totals);
        self::assertSame('Gruppe 3', $reading->sheet['group']);
        self::assertSame(100, $reading->inputTokens);
    }

    #[Test]
    public function anEmptyAnswerIsAnEmptyReading(): void
    {
        $reading = GroupSheetReadingParser::parse([], 'claude-sonnet-5-5', 1, 1);

        self::assertSame([], $reading->games);
        self::assertSame([], $reading->totals);
        self::assertSame('', $reading->sheet['date']);
    }
}
