<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Scoresheet\GameReading;
use App\Domain\Scoresheet\PlayerReading;
use App\Domain\Scoresheet\ScoresheetReading;
use App\Entity\Player;

/**
 * Readings like the SFFS example sheet: away team with two players (Z missing → three walkovers),
 * home wins 7:3, sets 25:13; C is marked uncertain.
 */
final class ScoresheetReadings
{
    private const array SETS = [
        1 => ['11:9', '11:9', '11:3'],
        2 => ['15:17', '8:11', '11:4', '12:14'],
        4 => ['4:11', '11:9', '11:6', '6:11', '4:11'],
        6 => ['8:11', '3:11', '11:9', '5:11'],
        7 => ['11:7', '11:9', '11:3'],
        9 => ['9:11', '8:11', '11:7', '11:6', '14:12'],
        10 => ['11:7', '3:11', '11:3', '6:11', '11:2'],
    ];

    /**
     * @param list<Player> $home three home players
     * @param list<Player> $away at least two away players
     * @param array<int, GameReading> $games overrides
     * @param array<string, PlayerReading> $lineup overrides
     * @param array{totals?: array{sets: string, points: string}, sheet?: array{homeTeam: string, awayTeam: string, category: string, date: string}} $sheet overrides
     */
    public static function example(
        array $home,
        array $away,
        array $games = [],
        array $lineup = [],
        array $sheet = [],
    ): ScoresheetReading {
        $certain = static fn(Player $player): PlayerReading => new PlayerReading(
            PlayerReading::PLAYER,
            $player->id->toRfc4122(),
            $player->person->fullName,
            true,
        );
        $walkover = new GameReading([], '', GameReading::WALKOVER_HOME, true);
        $played = array_map(
            static fn(array $sets): GameReading => new GameReading($sets, '', GameReading::PLAYED, true),
            self::SETS,
        );

        return new ScoresheetReading(
            $lineup
            + [
                'A' => $certain($home[0]),
                'B' => $certain($home[1]),
                'C' => new PlayerReading(
                    PlayerReading::PLAYER,
                    $home[2]->id->toRfc4122(),
                    $home[2]->person->fullName,
                    false,
                ),
                'X' => $certain($away[0]),
                'Y' => $certain($away[1]),
                'Z' => new PlayerReading(PlayerReading::ABSENT, null, '', true),
            ],
            ['home' => ['A', 'B'], 'away' => ['X', 'Y']],
            true,
            $games + $played + [3 => $walkover, 5 => $walkover, 8 => $walkover],
            $sheet['sheet'] ?? ['homeTeam' => 'Heim 1', 'awayTeam' => 'Gast 1', 'category' => 'A', 'date' => '7.9.27'],
            $sheet['totals'] ?? ['sets' => '25:13', 'points' => '7:3'],
            '',
            'claude-opus-5-5',
            2100,
            1300,
        );
    }
}
