<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Scoresheet;

use App\Domain\Scoresheet\GameReading;
use App\Domain\Scoresheet\PlayerReading;
use App\Domain\Scoresheet\ScoresheetReadingParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ScoresheetReadingParserTest extends TestCase
{
    #[Test]
    public function parsesAnAnswerMatchingTheSchema(): void
    {
        $reading = ScoresheetReadingParser::parse(
            [
                'sheet' => [
                    'home_team' => 'Swisslife 2',
                    'away_team' => 'ZKB 2',
                    'category' => 'B',
                    'date' => '3.12.26',
                ],
                'lineup' => [
                    [
                        'position' => 'A',
                        'kind' => 'player',
                        'player_id' => 'p1',
                        'written_name' => 'Torsten Steiger',
                        'certain' => true,
                    ],
                    ['position' => 'Z', 'kind' => 'absent', 'player_id' => '', 'written_name' => '', 'certain' => true],
                ],
                'doubles' => ['home' => ['A', 'B'], 'away' => ['X', 'Y'], 'certain' => false],
                'games' => [
                    [
                        'number' => 1,
                        'sets' => ['11:9', ' 11:9 ', '11:3'],
                        'set_score' => '',
                        'outcome' => 'played',
                        'certain' => true,
                    ],
                    ['number' => 3, 'sets' => [], 'set_score' => '', 'outcome' => 'walkover_home', 'certain' => true],
                ],
                'totals' => ['sets' => '25:13', 'points' => '7:3'],
                'remarks' => '',
            ],
            'claude-opus-5-5',
            1800,
            900,
        );

        self::assertSame('p1', $reading->lineup['A']->playerId);
        self::assertSame(PlayerReading::ABSENT, $reading->lineup['Z']->kind);
        self::assertNull($reading->lineup['Z']->playerId);
        self::assertSame(['home' => ['A', 'B'], 'away' => ['X', 'Y']], $reading->doubles);
        self::assertFalse($reading->doublesCertain);
        self::assertSame(['11:9', '11:9', '11:3'], $reading->games[1]->sets);
        self::assertSame(GameReading::WALKOVER_HOME, $reading->games[3]->outcome);
        self::assertSame('ZKB 2', $reading->sheet['awayTeam']);
        self::assertSame(['sets' => '25:13', 'points' => '7:3'], $reading->totals);
        self::assertSame([1800, 900], [$reading->inputTokens, $reading->outputTokens]);
    }

    #[Test]
    public function dropsWhateverDoesNotFit(): void
    {
        $reading = ScoresheetReadingParser::parse(
            [
                'lineup' => [
                    ['position' => 'Q', 'kind' => 'player', 'player_id' => 'p1'],
                    ['position' => 'A', 'kind' => 'captain', 'player_id' => 'p1', 'certain' => 'yes'],
                    ['position' => 'A', 'kind' => 'player', 'player_id' => 'p2', 'certain' => true],
                    'not an object',
                ],
                'doubles' => ['home' => ['A', 'A', 'W', 7], 'away' => 'X/Y'],
                'games' => [
                    ['number' => '2', 'sets' => ['11:5']],
                    ['number' => 0],
                    ['number' => 4, 'sets' => [11, null, '11:7'], 'outcome' => 'forfeit'],
                ],
                'totals' => 'many',
                'remarks' => ['<script>'],
            ],
            'claude-opus-5-5',
            0,
            0,
        );

        self::assertSame(['A'], array_keys($reading->lineup), 'Unknown positions and duplicates are dropped');
        self::assertSame(PlayerReading::UNKNOWN, $reading->lineup['A']->kind, 'Unknown kinds are not trusted');
        self::assertFalse($reading->lineup['A']->certain, 'Only a real true is certain');
        self::assertSame(['home' => ['A'], 'away' => []], $reading->doubles);
        self::assertSame([4], array_keys($reading->games));
        self::assertSame(['11:7'], $reading->games[4]->sets);
        self::assertSame(GameReading::PLAYED, $reading->games[4]->outcome);
        self::assertSame(['sets' => '', 'points' => ''], $reading->totals);
        self::assertSame('', $reading->remarks);
    }
}
