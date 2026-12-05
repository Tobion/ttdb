<?php

declare(strict_types=1);

namespace App\Story;

use App\Domain\Match\GameResult;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\MatchReport;
use App\Domain\Match\SetScore;
use App\Domain\Match\Side;
use App\Entity\TeamMatch;

use function Zenstruck\Foundry\faker;

/**
 * Match reports for the development data ({@see LeagueScheduleFixture}): random results and special cases.
 */
final class RandomMatchReports
{
    public static function random(TeamMatch $match): MatchReport
    {
        $format = $match->competition->format;
        $players = [
            Side::Home->value => $match->homeTeam?->players() ?? [],
            Side::Away->value => $match->awayTeam?->players() ?? [],
        ];
        $lineup = [];

        foreach ([Side::Home, Side::Away] as $side) {
            foreach ($format->positions($side) as $index => $position) {
                $lineup[$position] = $players[$side->value][$index] ?? null;
            }
        }

        $games = [];

        foreach ($format->games() as $definition) {
            $games[$definition->number] = self::randomGame();
        }

        return new MatchReport(
            $lineup,
            [
                Side::Home->value => array_slice($players[Side::Home->value], offset: 0, length: 2),
                Side::Away->value => array_slice($players[Side::Away->value], offset: 0, length: 2),
            ],
            $games,
            $match->scheduledAt,
            $match->scheduledAt?->modify('+2 hours'),
            null,
        );
    }

    /**
     * The away team appeared with two players: nobody at Z, its games (C-Z, A-Z, B-Z) are walkovers.
     */
    public static function withoutPlayerZ(MatchReport $report): MatchReport
    {
        $lineup = $report->lineup;
        unset($lineup['Z']);
        $walkover = GameResult::walkover(Side::Home, MatchFormat::SETS_TO_WIN);

        return new MatchReport(
            $lineup,
            $report->doubles,
            [3 => $walkover, 5 => $walkover, 8 => $walkover] + $report->games,
            $report->startedAt,
            $report->endedAt,
            'Gast nur zu zweit angetreten.',
        );
    }

    /**
     * Y played but is not in the player list (e.g. no licence yet).
     */
    public static function withUnknownPlayerY(MatchReport $report): MatchReport
    {
        return new MatchReport(
            ['Y' => null] + $report->lineup,
            $report->doubles,
            $report->games,
            $report->startedAt,
            $report->endedAt,
            'Spieler Y hat noch keine Lizenz.',
        );
    }

    private static function randomGame(): GameResult
    {
        $faker = faker();
        $won = [Side::Home->value => 0, Side::Away->value => 0];
        $sets = [];

        while (max($won) < MatchFormat::SETS_TO_WIN) {
            $winner = $faker->boolean() ? Side::Home : Side::Away;
            $loserPoints = $faker->boolean(15) ? $faker->numberBetween(10, 14) : $faker->numberBetween(2, 9);
            $sets[] = SetScore::wonBy($winner, $loserPoints);
            ++$won[$winner->value];
        }

        return GameResult::fromSets($sets, MatchFormat::SETS_TO_WIN);
    }
}
