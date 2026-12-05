<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

use App\Domain\Match\Side;

/**
 * Instructions, match context and output schema for reading an SFS "Matchblatt" photo (SPEC §2.2.4).
 */
final class ScoresheetPrompt
{
    public const string SYSTEM = <<<'TXT'
        You read photos of handwritten table tennis match forms of the Swiss company sports league
        (SFS "Matchblatt / Feuille de match", German/French) and return their content as JSON.

        The form: header with the home club ("Platzclub") and the away club ("Gastclub"), round ("Runde"),
        category ("Kategorie"), place and date at the bottom, captains' signatures. Each team has three
        lineup positions – home A, B, C; away X, Y, Z – with columns licence number, name and
        classification ("Klass"). Usually only the name is filled in. The doubles pair is marked by a
        ticked box (A/B, A/C, B/C and X/Y, X/Z, Y/Z). Then the games in a fixed order with up to five
        sets, the set result ("Sätze"), the winner's name and the points; at the bottom the
        "Endresultat" (total sets and total points) and "Bemerkungen" (remarks). The form has a column
        with the cup game order ("Cup / coupe") next to the league order ("MM/CE"); use the order given in
        the match context.

        Reading rules:
        - Set scores are written from the home team's view: "15:17" means the home player had 15 points.
          Report every set as "home:away" with plain numbers, e.g. "11:9".
        - Handwriting does not follow the printed rows: lines drift up or down and empty rows are
          skipped. Identify the games by their order, the set results, the winners' names and the points,
          and check that they are consistent.
        - Crossed-out entries are corrections: ignore them. This applies to scores and to names – if a
          name is crossed out and another one is written next to or above it, the remaining name is the
          player who played. A position with only crossed-out names is uncertain.
        - A position without a name means nobody played there ("absent"). The games of a missing player
          have no set scores; they are won by walkover by the opponent ("walkover_home" when the away
          player is missing, "walkover_away" when the home player is missing).
        - Choose players only from the registered players listed in the match context, by name; the
          handwritten name may be abbreviated, a first name only or hard to read. A licence number or
          classification, where written, helps to decide between similar names. If no listed player
          fits, use kind "unknown" and keep the written name. Never invent a player id.
        - If only the set result of a game is legible, put it in "set_score" and leave "sets" empty.
        - If something is unclear, give your best reading and set "certain" to false. Do not guess
          silently: "certain" true means you are confident.
        - Copy the written "Endresultat" as it is (e.g. sets "25:13", points "7:3"), even if it seems wrong.
        - Return the header as written (team names, category, date); empty strings for anything missing.
        TXT;

    /**
     * The user message text: match context with the game order and the registered players.
     */
    public static function context(ScoresheetContext $context): string
    {
        $games = [];

        foreach ($context->format->games() as $definition) {
            $games[] = sprintf('%d. %s', $definition->number, $definition->label);
        }

        return implode("\n", [
            'Match context:',
            sprintf('- Home team (Platzclub): %s', $context->homeTeam),
            sprintf('- Away team (Gastclub): %s', $context->awayTeam),
            sprintf('- Category: %s', $context->category ?? 'unknown'),
            sprintf('- Scheduled date: %s', $context->date?->format('d.m.Y') ?? 'unknown'),
            sprintf(
                '- Home positions: %s; away positions: %s',
                implode(', ', $context->format->positions(Side::Home)),
                implode(', ', $context->format->positions(Side::Away)),
            ),
            '- Game order: ' . implode(', ', $games),
            '',
            'Registered players of the home club (id, name, licence number, classification):',
            ...self::roster($context->homePlayers),
            '',
            'Registered players of the away club (id, name, licence number, classification):',
            ...self::roster($context->awayPlayers),
            '',
            'Read the attached match form and return the JSON.',
        ]);
    }

    /**
     * JSON schema of the answer (structured output: every property required, no additional properties).
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $string = ['type' => 'string'];
        $positions = ['type' => 'string', 'enum' => ['A', 'B', 'C', 'X', 'Y', 'Z']];

        return self::object([
            'sheet' => self::object([
                'home_team' => $string,
                'away_team' => $string,
                'category' => $string,
                'date' => $string,
            ]),
            'lineup' => [
                'type' => 'array',
                'items' => self::object([
                    'position' => $positions,
                    'kind' => [
                        'type' => 'string',
                        'enum' => [PlayerReading::PLAYER, PlayerReading::UNKNOWN, PlayerReading::ABSENT],
                    ],
                    'player_id' => $string,
                    'written_name' => $string,
                    'certain' => ['type' => 'boolean'],
                ]),
            ],
            'doubles' => self::object([
                'home' => ['type' => 'array', 'items' => $positions],
                'away' => ['type' => 'array', 'items' => $positions],
                'certain' => ['type' => 'boolean'],
            ]),
            'games' => [
                'type' => 'array',
                'items' => self::object([
                    'number' => ['type' => 'integer'],
                    'sets' => ['type' => 'array', 'items' => $string],
                    'set_score' => $string,
                    'outcome' => [
                        'type' => 'string',
                        'enum' => [
                            GameReading::PLAYED,
                            GameReading::WALKOVER_HOME,
                            GameReading::WALKOVER_AWAY,
                            GameReading::NOT_PLAYED,
                        ],
                    ],
                    'certain' => ['type' => 'boolean'],
                ]),
            ],
            'totals' => self::object(['sets' => $string, 'points' => $string]),
            'remarks' => $string,
        ]);
    }

    /**
     * @param list<RosterPlayer> $players
     *
     * @return list<string>
     */
    private static function roster(array $players): array
    {
        if ([] === $players) {
            return ['(none)'];
        }

        return array_map(static fn(RosterPlayer $player): string => sprintf(
            '- %s | %s | %s | %s',
            $player->id,
            $player->name,
            $player->licenceNumber ?? '–',
            $player->classification ?? '–',
        ), $players);
    }

    /**
     * @param array<string, array<string, mixed>> $properties
     *
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
