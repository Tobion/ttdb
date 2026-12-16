<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use App\Domain\Scoresheet\PlayerReading;
use App\Domain\Scoresheet\ScoresheetReading;
use App\Entity\Player;
use App\Entity\TeamMatch;

/**
 * Maps a {@see ScoresheetReading} onto the report form – never trusting it (SPEC §2.2.4): player ids
 * must be selectable players of the right team, scores go through the normal parser; then
 * {@see ScoresheetChecks} compares the totals and the header with the match.
 */
final class ScoresheetPrefill
{
    /**
     * @param array<string, array<string, array{player: Player, label: string, group: string}>> $players side => id => player
     *                                                                                 ({@see MatchPlayerChoices})
     */
    public static function map(TeamMatch $match, ScoresheetReading $reading, array $players): ScoresheetPrefillResult
    {
        $data = MatchReportData::forMatch($match);
        $format = $match->competition->format;
        $uncertain = [];

        foreach ([Side::Home, Side::Away] as $side) {
            foreach ($format->positions($side) as $position) {
                [$data->lineup[$position], $certain] = self::player(
                    $reading->lineup[$position] ?? null,
                    $players[$side->value],
                );

                if (!$certain) {
                    $uncertain[] = 'lineup.' . $position;
                }
            }

            if (
                MatchFormat::League3v3 === $format
                && !self::doubles($data, $side, $reading->doubles[$side->value], $reading->doublesCertain)
            ) {
                $uncertain[] = 'doubles.' . $side->value;
            }
        }

        $results = [];

        foreach ($format->games() as $definition) {
            $game = $reading->games[$definition->number] ?? null;
            $data->games[$definition->number] = GameInputData::fromReading($game);
            $result = $data->games[$definition->number]->result();

            if (null !== $result) {
                $results[$definition->number] = $result;
            }

            if (null === $game || !$game->certain || null === $result) {
                $uncertain[] = 'games.' . $definition->number;
            }
        }

        if ('' !== $reading->remarks) {
            $data->remarks = $reading->remarks;
        }

        $warnings = ScoresheetChecks::header($match, $reading);
        $totals = ScoresheetChecks::totals($reading, $results, count($format->games()));

        if (null !== $totals) {
            $warnings[] = $totals;
            // The mismatch can't be pinned to a game: all of them must be checked.
            foreach ($format->games() as $definition) {
                $uncertain[] = 'games.' . $definition->number;
            }
        }

        return new ScoresheetPrefillResult($data, array_values(array_unique($uncertain)), $warnings);
    }

    /**
     * @param array<string, array{player: Player, label: string, group: string}> $selectable id => player
     *
     * @return array{?string, bool} form value, certain
     */
    private static function player(?PlayerReading $reading, array $selectable): array
    {
        return match (true) {
            null === $reading => [null, false],
            PlayerReading::ABSENT === $reading->kind => [MatchReportData::NO_PLAYER, $reading->certain],
            PlayerReading::PLAYER === $reading->kind && array_key_exists((string) $reading->playerId, $selectable) => [
                (string) $reading->playerId,
                $reading->certain,
            ],
            // An unknown player always needs a look (and an id we don't know is not trusted).
            default => [MatchReportData::UNKNOWN_PLAYER, false],
        };
    }

    /**
     * The doubles pair from the ticked box (two lineup positions of the side).
     *
     * @param list<string> $positions
     *
     * @return bool certain
     */
    private static function doubles(MatchReportData $data, Side $side, array $positions, bool $certain): bool
    {
        $own = array_values(array_intersect($positions, MatchFormat::League3v3->positions($side)));

        if (2 !== count($own)) {
            return false;
        }

        $data->doubles[$side->value . '1'] = $data->lineup[$own[0]] ?? null;
        $data->doubles[$side->value . '2'] = $data->lineup[$own[1]] ?? null;

        return $certain;
    }
}
