<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * Instructions, group context and output schema for reading the photo of a tournament group's sheet
 * (templates/print/tournament_group.html.twig, SPEC §2.3).
 */
final class GroupSheetPrompt
{
    public const string WINNER_A = 'a';
    public const string WINNER_B = 'b';
    private const string NO_WINNER = 'none';

    public const string SYSTEM = <<<'TXT'
        You read photos of table tennis tournament group sheets (round robin, German) that were printed
        and filled in by hand, and return their content as JSON.

        The form: a printed header with the tournament, category, round and group, the date ("Datum"),
        venue and group leader. Then the table of the players, with their number of wins and their sets
        ("won:lost") written by hand. Then the table of the games, one per row: row number, player A,
        player B, the columns "1. Satz" to "5. Satz" for the set scores and the winner ("Sieger"). The
        player names are printed, the results are handwritten. Some groups use another form with the same
        content.

        Reading rules:
        - Identify every game by its two players, not only by its line: "row" is the number of that game
          in the group context, also if the sheet lists the games in another order.
        - Set scores are written from player A's view: "15:17" means player A had 15 points. Report every
          set as "A:B" with plain numbers, e.g. "11:9". If the sheet has the two players of a game the
          other way round than the context, swap the scores so that they are from the view of the
          context's player A.
        - A single number as a set score is the shorthand for the loser's points: "7" means 11:7 for
          player A, "-7" means 7:11. "0" and "-0" mean 11:0 and 0:11. Report the full score. From 10
          points on the winner has two more, e.g. "12" means 14:12.
        - Crossed-out entries are corrections: ignore them and read what is written instead.
        - If only the set result of a game is legible (e.g. "3:1"), put it in "set_score" and leave
          "sets" empty.
        - "outcome": "played" for a normal game. "walkover_home" when player A won without play (w.o.,
          opponent missing or given up), "walkover_away" when player B did. "not_played" when the sheet
          says that the game was not played, or the row is struck out without a result. "sets" and
          "set_score" are empty for all but "played".
        - Leave out the games with nothing written in their row.
        - "winner": the winner as written in the winner column ("a" for player A, "b" for player B),
          even if it contradicts the set scores; "none" if nothing is written or it is not legible.
        - If something is unclear, give your best reading and set "certain" to false. Do not guess
          silently: "certain" true means you are confident.
        - Copy the written wins and sets of the players as they are (e.g. "3", "9:4"), even if they seem
          wrong; empty strings for anything missing. "position" is the player's number in the context.
        - Return the header as it is on the sheet; empty strings for anything missing. The date as
          dd.mm.yyyy.
        TXT;

    /**
     * The user message text: the group with its players and games.
     */
    public static function context(GroupSheetContext $context): string
    {
        $player = static fn(int $position): string => sprintf('%s (%d)', $context->players[$position] ?? '', $position);

        return implode("\n", [
            'Group context:',
            sprintf('- Category: %s', $context->category),
            sprintf('- Round: %s', $context->round),
            sprintf('- Group: %s', $context->group),
            sprintf('- Scheduled date: %s', $context->date?->format('d.m.Y') ?? 'unknown'),
            '',
            'Players (position, name):',
            ...array_map(
                static fn(int $position, string $name): string => sprintf('%d. %s', $position, $name),
                array_keys($context->players),
                $context->players,
            ),
            '',
            'Games (row, player A – player B, with their positions):',
            ...array_map(
                static fn(int $index, array $pair): string => sprintf(
                    '%d. %s – %s',
                    $index + 1,
                    $player($pair[0]),
                    $player($pair[1]),
                ),
                array_keys($context->games),
                $context->games,
            ),
            '',
            'Read the attached group sheet and return the JSON.',
        ]);
    }

    /**
     * @return array<string, mixed> JSON schema of the answer
     */
    public static function schema(): array
    {
        $string = ['type' => 'string'];

        return AnswerSchema::object([
            'sheet' => AnswerSchema::object([
                'category' => $string,
                'round' => $string,
                'group' => $string,
                'date' => $string,
            ]),
            'games' => [
                'type' => 'array',
                'items' => AnswerSchema::object([
                    'row' => ['type' => 'integer'],
                    ...AnswerSchema::gameResult(),
                    'winner' => ['type' => 'string', 'enum' => [self::WINNER_A, self::WINNER_B, self::NO_WINNER]],
                ]),
            ],
            'players' => [
                'type' => 'array',
                'items' => AnswerSchema::object([
                    'position' => ['type' => 'integer'],
                    'wins' => $string,
                    'sets' => $string,
                ]),
            ],
        ]);
    }
}
