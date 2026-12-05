<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Scoresheet;

use App\Domain\Scoresheet\GameReading;
use App\Domain\Scoresheet\PlayerReading;
use App\Domain\Scoresheet\ScoresheetEvaluation;
use App\Domain\Scoresheet\ScoresheetReading;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ScoresheetEvaluationTest extends TestCase
{
    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/scoresheet-eval-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        file_put_contents(
            $this->directory . '/sheet.png',
            base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
                strict: true,
            ),
        );
        file_put_contents(
            $this->directory . '/case.json',
            data: (string) json_encode([
                'image' => 'sheet.png',
                'match' => ['home_team' => 'Heim 1', 'away_team' => 'Gast 1', 'date' => '2027-09-07'],
                'home_players' => ['Anna Alpha'],
                'away_players' => ['Xaver Xylo'],
                'expected' => [
                    'lineup' => ['A' => 'Anna Alpha', 'X' => 'Xaver Xylo', 'Z' => 'absent'],
                    'games' => ['1' => '11:9 11:9 11:3', '3' => 'walkover_home'],
                    'totals' => ['sets' => '6:0'],
                ],
            ]),
        );
    }

    #[\Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    #[Test]
    public function comparesAReadingWithTheExpectedResult(): void
    {
        $case = ScoresheetEvaluation::fromFile($this->directory . '/case.json');

        self::assertSame('case', $case->name);
        self::assertSame('image/png', $case->mediaType);
        self::assertSame(['h1'], array_map(static fn($player): string => $player->id, $case->context->homePlayers));

        $results = $case->compare(
            new ScoresheetReading(
                [
                    'A' => new PlayerReading(PlayerReading::PLAYER, 'h1', 'Anna', true),
                    'X' => new PlayerReading(PlayerReading::PLAYER, 'h1', 'Xaver', true),
                    'Z' => new PlayerReading(PlayerReading::ABSENT, null, '', true),
                ],
                ['home' => [], 'away' => []],
                true,
                [
                    1 => new GameReading(['11:9', '11:9', '11:3'], '', GameReading::PLAYED, true),
                    3 => new GameReading([], '3:0', GameReading::PLAYED, false),
                ],
                ['homeTeam' => '', 'awayTeam' => '', 'category' => '', 'date' => ''],
                ['sets' => '6:0', 'points' => ''],
                '',
                'claude-opus-5-5',
                0,
                0,
            ),
        );

        self::assertSame(
            [
                'A Anna Alpha=Anna Alpha',
                'X Xaver Xylo=Anna Alpha',
                'Z absent=absent',
                '1 11:9 11:9 11:3=11:9 11:9 11:3',
                '3 walkover_home=set 3:0',
                'sets 6:0=6:0',
            ],
            array_map(static fn(array $result): string => sprintf(
                '%s %s=%s',
                $result['field'],
                $result['expected'],
                $result['actual'],
            ), $results),
        );
    }
}
