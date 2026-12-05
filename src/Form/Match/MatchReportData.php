<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\Side;
use App\Entity\Player;
use App\Entity\TeamMatch;

/**
 * Form data of the match report. Players are referenced by id; "unknown" = "Unbekannter Spieler".
 */
final class MatchReportData
{
    public const string UNKNOWN_PLAYER = 'unknown';

    /** @var array<string, string|null> position => player id */
    public array $lineup = [];

    /** @var array<string, string|null> home1, home2, away1, away2 => player id (league doubles) */
    public array $doubles = [];

    /** @var array<int, GameInputData> game number => input */
    public array $games = [];

    public ?\DateTimeImmutable $startedAt = null;

    public ?\DateTimeImmutable $endedAt = null;

    public ?string $remarks = null;

    public static function forMatch(TeamMatch $match): self
    {
        $data = new self();
        $format = $match->competition->format;

        foreach ([Side::Home, Side::Away] as $side) {
            foreach ($format->positions($side) as $position) {
                $data->lineup[$position] = $match->lineup->isEmpty()
                    ? null
                    : self::choice($match->lineupPlayer($side, $position));
            }
        }

        foreach ($format->games() as $definition) {
            $data->games[$definition->number] = new GameInputData();
        }

        foreach ($match->games as $game) {
            $data->games[$game->number] = GameInputData::fromGame($game);

            if ($game->type->playersPerSide() === 2) {
                [$data->doubles['home1'], $data->doubles['home2']] = array_map(
                    self::choice(...),
                    $game->playersOf(Side::Home),
                );
                [$data->doubles['away1'], $data->doubles['away2']] = array_map(
                    self::choice(...),
                    $game->playersOf(Side::Away),
                );
            }
        }

        $data->startedAt = $match->startedAt;
        $data->endedAt = $match->endedAt;
        $data->remarks = $match->remarks;

        return $data;
    }

    private static function choice(?Player $player): string
    {
        return null === $player ? self::UNKNOWN_PLAYER : $player->id->toRfc4122();
    }
}
