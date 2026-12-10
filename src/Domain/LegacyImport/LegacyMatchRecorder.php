<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Match\GameDefinition;
use App\Domain\Match\Side;
use App\Entity\Player;
use App\Entity\TeamMatch;

/**
 * Writes a reconstructed legacy match onto a team match: lineup, games and totals (PLAN M16). Unlike the
 * match report form (MatchReporter) it doesn't move cup winners on – the legacy pairings are imported as
 * they are – and doesn't record a schedule change.
 */
final class LegacyMatchRecorder
{
    /**
     * @param array<int, Player> $players by licence number
     *
     * @throws LegacyDataProblem if a player of the match is unknown
     */
    public static function record(TeamMatch $match, ReconstructedMatch $reconstructed, array $players): void
    {
        $format = $match->competition->format;
        // Licence number 0 (or one the old app did not know): a player who played but was not recorded –
        // an unknown player at the position (e.g. 2006/07 match 56).
        $player = static fn(int $licence): ?Player => $players[$licence] ?? null;

        foreach ([Side::Home, Side::Away] as $side) {
            foreach ($format->positions($side) as $position) {
                $licence = $reconstructed->lineup[$position] ?? null;

                if (null === $licence) {
                    $match->leavePositionEmpty($side, $position);

                    continue;
                }

                $match->lineUp($side, $position, $player($licence));
            }
        }

        foreach ($format->games() as $definition) {
            $match->recordGame(
                $definition,
                $reconstructed->results[$definition->number],
                self::players($definition, Side::Home, $reconstructed, $player),
                self::players($definition, Side::Away, $reconstructed, $player),
            );
        }

        $match->complete();
    }

    /**
     * @param \Closure(int): ?Player $player
     *
     * @return list<Player|null> the players of the game on that side, without absent positions (null = unknown)
     */
    private static function players(
        GameDefinition $definition,
        Side $side,
        ReconstructedMatch $reconstructed,
        \Closure $player,
    ): array {
        // Doubles: the players stored with the game, whoever they are (in the cup too: a substitute could
        // play the doubles only). League doubles not stored: inferred from the totals (played) – unknown
        // players; walkover or not played – nobody.
        $licences = $reconstructed->doubles[Side::Home === $side ? 'home' : 'away'];

        if (2 === $definition->type->playersPerSide() && [] !== $licences) {
            return array_map($player, $licences);
        }

        if ($definition->hasFreePlayerChoice()) {
            return in_array($definition->number, $reconstructed->inferred, strict: true) ? [null, null] : [];
        }

        $positions = Side::Home === $side ? $definition->homePositions : $definition->awayPositions;
        // Absent positions (null) left out; licence 0 is an unknown player who played.
        $licences = array_filter(
            array_map(static fn(string $position): ?int => $reconstructed->lineup[$position] ?? null, $positions),
            static fn(?int $licence): bool => null !== $licence,
        );

        return array_values(array_map($player, $licences));
    }
}
