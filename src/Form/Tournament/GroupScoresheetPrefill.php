<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Match\GameInputParser;
use App\Domain\Match\InvalidScore;
use App\Domain\Match\Side;
use App\Domain\Scoresheet\GameReading;
use App\Domain\Scoresheet\GroupSheetReading;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Form\Match\GameInputData;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Maps a {@see GroupSheetReading} onto the games of the group – never trusting it (SPEC §2.3): scores go through
 * the normal parser and are compared with the written winners and the players' written wins and sets.
 */
final class GroupScoresheetPrefill
{
    /**
     * @param list<array{int, TournamentEntry, TournamentEntry}> $order the games in the order of the sheet
     *                                                        ({@see \App\Domain\Tournament\GroupGameOrder})
     */
    public static function map(
        TournamentGroup $group,
        GroupSheetReading $reading,
        array $order,
    ): GroupScoresheetPrefillResult {
        $games = [];
        $results = [];
        $doubts = [];

        foreach ($order as $index => [$number, $home, $away]) {
            $game = $reading->games[$index + 1] ?? null;

            if (null === $game) {
                // Nothing written: not played yet, or overlooked – worth a look.
                $doubts[$number][] = new TranslatableMessage('scoresheet.group.doubt.empty');

                continue;
            }

            $games[$number] = self::input($game, $reading->winners[$index + 1] ?? null);

            $doubts[$number] = self::doubts($game);

            try {
                $results[$number] = $games[$number]->parse();
            } catch (InvalidScore $exception) {
                $doubts[$number][] = new TranslatableMessage(
                    $exception->messageKey,
                    $exception->parameters,
                    'validators',
                );
            }

            // Nothing written as winner is fine.
            if (array_key_exists($index + 1, $reading->winners)) {
                $doubts[$number][] = GroupScoresheetChecks::winner(
                    $reading->winners[$index + 1],
                    $results[$number] ?? null,
                    $home,
                    $away,
                );
            }
        }

        // Only a complete sheet can be compared with the players' totals.
        $totals = count($results) === count($order)
            ? GroupScoresheetChecks::totals($group, $reading, $order, $results)
            : ['warnings' => [], 'doubts' => []];

        foreach ($totals['doubts'] as $number => $messages) {
            $doubts[$number] = [...($doubts[$number] ?? []), ...$messages];
        }

        return new GroupScoresheetPrefillResult(
            $games,
            array_filter(array_map(static fn(array $messages): array => array_values(array_filter(
                $messages,
            )), $doubts)),
            [...GroupScoresheetChecks::header($group, $reading), ...$totals['warnings']],
        );
    }

    /**
     * @return list<?TranslatableMessage> what Claude was not sure about
     */
    private static function doubts(GameReading $game): array
    {
        if ($game->certain) {
            return [];
        }

        return [
            '' === $game->doubt
                ? new TranslatableMessage('scoresheet.group.doubt.unsure')
                : new TranslatableMessage('scoresheet.group.doubt.unsure_because', ['%reason%' => $game->doubt]),
        ];
    }

    /**
     * A winner without any sets won by walkover, also if Claude did not say so.
     */
    private static function input(GameReading $game, ?Side $winner): GameInputData
    {
        $input = GameInputData::fromReading($game);
        $isWalkover = in_array($game->outcome, [GameReading::WALKOVER_HOME, GameReading::WALKOVER_AWAY], strict: true);

        if (null !== $winner && !$isWalkover && [] === $game->sets && '' === $game->setScore) {
            $input->outcome = Side::Home === $winner
                ? GameInputParser::OUTCOME_WALKOVER_HOME
                : GameInputParser::OUTCOME_WALKOVER_AWAY;
        }

        return $input;
    }
}
