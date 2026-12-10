<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Match\GameDefinition;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;

/**
 * Rebuilds the lineup of a legacy team match from its stored games (PLAN M16). The old app stored only the
 * games that were played – no lineup, no walkovers – in the fixed game order, skipping every game with an
 * absent player. A lineup (players at positions, missing positions left empty) is valid if the singles it
 * implies between present players are exactly the stored ones; the one matching the stored order is taken
 * (the old league form wrote the singles in game order), otherwise the first valid one – results are the same
 * either way, only the A/B/C labels could differ. Games between present players that weren't stored were not
 * played (cup matches often ended once decided); they are reported as missing. The game results follow from {@see LegacyResults}.
 */
final class LineupReconstructor
{
    /**
     * @param list<LegacyGame> $games the stored games in storage order
     * @param ?LegacyTotals $totals the stored match totals: a single missing game is inferred from them
     *
     * @throws LegacyDataProblem if no lineup fits the stored games
     */
    public static function reconstruct(
        MatchFormat $format,
        array $games,
        ?LegacyTotals $totals = null,
    ): ReconstructedMatch {
        try {
            return self::fromGames($format, $games, $totals);
        } catch (LegacyDataProblem $problem) {
            return self::withRepeatedSingles($format, $games, $totals) ?? throw $problem;
        }
    }

    /**
     * A single stored twice instead of another one (e.g. 2011/12 match 148: A-X and C-Z twice, B-Z and A-Y
     * missing): the lineup follows from the other singles, the first copy is the stored pairing and the later
     * copies are the games not stored, in game order (the old form was filled in game order) – only if the
     * result then matches the stored totals. With equal copies (match 148) the result is certain; otherwise
     * (2016/17 cup match 306: 0:3 and 3:1) only the match result is, not which game was which.
     *
     * @param list<LegacyGame> $games
     */
    private static function withRepeatedSingles(
        MatchFormat $format,
        array $games,
        ?LegacyTotals $totals,
    ): ?ReconstructedMatch {
        $unique = [];
        $copies = [];

        foreach ($games as $game) {
            if (array_key_exists(self::key($game), $unique)) {
                $copies[] = $game;

                continue;
            }

            $unique[self::key($game)] = $game;
        }

        if (null === $totals || [] === $copies) {
            return null;
        }

        try {
            $match = self::fromGames($format, array_values($unique), null);
        } catch (LegacyDataProblem) {
            return null;
        }

        if (count($match->missing) !== count($copies)) {
            return null;
        }

        $results = $match->results;

        foreach ($match->missing as $index => $number) {
            $results[$number] = LegacyResults::played($copies[$index]);
        }

        if (!LegacyTotals::of($results)->equals($totals)) {
            return null;
        }

        return new ReconstructedMatch($match->lineup, $match->doubles, $results, repeated: $match->missing);
    }

    private static function key(LegacyGame $game): string
    {
        return implode('+', $game->home) . '-' . implode('+', $game->away);
    }

    /**
     * @param list<LegacyGame> $games
     *
     * @throws LegacyDataProblem
     */
    private static function fromGames(MatchFormat $format, array $games, ?LegacyTotals $totals): ReconstructedMatch
    {
        $singles = array_values(array_filter($games, static fn(LegacyGame $game): bool => !$game->isDoubles()));
        $doubles = array_values(array_filter($games, static fn(LegacyGame $game): bool => $game->isDoubles()));

        if (count($doubles) > 1) {
            throw new LegacyDataProblem(sprintf('%d doubles stored, at most one expected.', count($doubles)));
        }

        // A doubles player who played no single (2017/18 cup match 306) gets no position: the doubles keeps
        // its stored players, whoever they are.
        $candidates = self::candidates($format, $singles, $doubles);

        if ([] === $candidates) {
            $candidates = self::candidates($format, $singles, []);
        }

        if ([] === $candidates) {
            throw new LegacyDataProblem('No lineup fits the stored singles.');
        }

        $best = max(array_column($candidates, 'rank'));
        $lineup = array_values(array_filter(
            $candidates,
            static fn(array $candidate): bool => $candidate['rank'] === $best,
        ))[0]['lineup'];
        [$results, $missing] = LegacyResults::of($format, $lineup, $singles, $doubles[0] ?? null);
        $inferred = null === $totals ? null : MissingGameInference::infer($results, $missing, $totals);

        if (null !== $inferred) {
            $results[$missing[0]] = $inferred;
        }

        return new ReconstructedMatch(
            $lineup,
            ['home' => $doubles[0]->home ?? [], 'away' => $doubles[0]->away ?? []],
            $results,
            null === $inferred ? $missing : [],
            null === $inferred ? [] : $missing,
        );
    }

    /**
     * The lineups under which the stored singles fit, ranked: exact fits first (they determine the absent
     * positions), then the stored order.
     *
     * @param list<LegacyGame> $singles
     * @param list<LegacyGame> $doubles doubles whose players get positions too
     *
     * @return list<array{lineup: array<string, int>, rank: int}>
     */
    private static function candidates(MatchFormat $format, array $singles, array $doubles): array
    {
        $candidates = [];

        foreach (self::assignments(
            $format->positions(Side::Home),
            self::players($singles, $doubles, Side::Home),
        ) as $home) {
            foreach (self::assignments(
                $format->positions(Side::Away),
                self::players($singles, $doubles, Side::Away),
            ) as $away) {
                $fit = self::singlesOrder($format, $home, $away, $singles);

                if (null !== $fit) {
                    $candidates[] = [
                        'lineup' => $home + $away,
                        'rank' => ($fit['exact'] ? 2 : 0) + ($fit['order'] === self::sorted($fit['order']) ? 1 : 0),
                    ];
                }
            }
        }

        return $candidates;
    }

    /**
     * The side's licence numbers in order of first appearance.
     *
     * @param list<LegacyGame> $singles
     * @param list<LegacyGame> $doubles
     *
     * @return list<int>
     */
    private static function players(array $singles, array $doubles, Side $side): array
    {
        // array_unique keeps the first occurrence: the order of appearance
        return array_values(array_unique(array_merge(...array_map(static fn(LegacyGame $game): array => Side::Home
            === $side
                ? $game->home
                : $game->away, [...$singles, ...$doubles]))));
    }

    /**
     * Every way to put the players at the positions (the remaining positions stay empty).
     *
     * @param list<string> $positions
     * @param list<int> $players
     *
     * @return list<array<string, int>>
     */
    private static function assignments(array $positions, array $players): array
    {
        if ([] === $players) {
            return [[]];
        }

        $assignments = [];
        $player = array_shift($players);

        foreach ($positions as $index => $position) {
            $rest = $positions;
            unset($rest[$index]);

            foreach (self::assignments(array_values($rest), $players) as $assignment) {
                $assignments[] = [$position => $player] + $assignment;
            }
        }

        return $assignments;
    }

    /**
     * The game numbers of the stored singles under the lineup, in storage order, and whether the stored singles
     * are all singles between the present players (exact) or only some of them (games not played, e.g. a cup
     * match ended once decided); null if a stored single doesn't fit the lineup.
     *
     * @param array<string, int> $home
     * @param array<string, int> $away
     * @param list<LegacyGame> $singles
     *
     * @return ?array{order: list<int>, exact: bool}
     */
    private static function singlesOrder(MatchFormat $format, array $home, array $away, array $singles): ?array
    {
        $expected = [];

        foreach (self::singlesDefinitions($format) as $definition) {
            $homePlayer = $home[$definition->homePositions[0]] ?? null;
            $awayPlayer = $away[$definition->awayPositions[0]] ?? null;

            if (null !== $homePlayer && null !== $awayPlayer) {
                $expected[$homePlayer . '-' . $awayPlayer] = $definition->number;
            }
        }

        if (count($singles) > count($expected)) {
            return null;
        }

        $order = [];

        foreach ($singles as $game) {
            $number = $expected[$game->home[0] . '-' . $game->away[0]] ?? null;

            if (null === $number || in_array($number, $order, strict: true)) {
                return null;
            }

            $order[] = $number;
        }

        return ['order' => $order, 'exact' => count($order) === count($expected)];
    }

    /**
     * @return list<GameDefinition>
     */
    private static function singlesDefinitions(MatchFormat $format): array
    {
        return array_values(array_filter(
            $format->games(),
            static fn(GameDefinition $definition): bool => 1 === $definition->type->playersPerSide(),
        ));
    }

    /**
     * @param list<int> $numbers
     *
     * @return list<int>
     */
    private static function sorted(array $numbers): array
    {
        sort($numbers);

        return $numbers;
    }
}
