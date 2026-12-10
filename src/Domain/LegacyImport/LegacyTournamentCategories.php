<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * The category of each ranking tournament evening of a legacy season (PLAN M16). The old app stored none, and
 * the classification ranges of the categories changed over the years. Played to the end, a season's final
 * round has one evening per category: each final starts a category, and the other evenings join the one most
 * of their players played in – the evening with the clearest majority first (a player who changed category
 * once, like 2008/09 licence 2987, doesn't merge two). Without a final (a season cut short, 2020/21, or a
 * running one), players who met on an evening – directly or through others – form one category; with at most
 * as many such groups as categories, they are the categories, otherwise the groups get the category most of
 * their players have by their classification. Categories are named strongest (highest average
 * classification) first.
 */
final class LegacyTournamentCategories
{
    /**
     * @param array<int, list<int>> $evenings event number => licence numbers of the participants
     * @param list<int> $finals event numbers of the final round played (none: no final yet)
     * @param array<int, int> $classifications licence number => classification
     * @param list<string> $names category names, strongest first
     * @param \Closure(int): string $byClassification the category name of a classification
     *
     * @return array{array<int, string>, int} category name by event number, number of player groups
     */
    public static function of(
        array $evenings,
        array $finals,
        array $classifications,
        array $names,
        \Closure $byClassification,
    ): array {
        $groups = (
            [] !== $finals && count($finals) <= count($names) ? self::fromFinals($evenings, $finals) : null
        ) ?? self::groups($evenings);
        $classification = static fn(int $licence): int => $classifications[$licence] ?? 0;
        $nameOf = count($groups) <= count($names)
            ? self::byStrength($groups, $names, $classification)
            : self::byMajority($groups, $classification, $byClassification);
        $categories = [];

        foreach ($groups as $index => $group) {
            foreach ($group['events'] as $event) {
                $categories[$event] = $nameOf[$index];
            }
        }

        ksort($categories);

        return [$categories, count($groups)];
    }

    /**
     * The groups ranked by the average classification of their players, the strongest first.
     *
     * @param list<array{players: list<int>, events: list<int>}> $groups
     * @param list<string> $names
     * @param \Closure(int): int $classification
     *
     * @return array<int, string> category name by group index
     */
    private static function byStrength(array $groups, array $names, \Closure $classification): array
    {
        $averages = array_map(static function (array $group) use ($classification): float {
            $known = array_filter(
                array_map($classification, $group['players']),
                static fn(int $class): bool => $class > 0,
            );

            return [] === $known ? 0.0 : array_sum($known) / count($known);
        }, $groups);
        arsort($averages);

        return array_combine(array_keys($averages), array_slice($names, offset: 0, length: count($averages)));
    }

    /**
     * Each group gets the category most of its players have by their classification.
     *
     * @param list<array{players: list<int>, events: list<int>}> $groups
     * @param \Closure(int): int $classification
     * @param \Closure(int): string $byClassification
     *
     * @return array<int, string> category name by group index
     */
    private static function byMajority(array $groups, \Closure $classification, \Closure $byClassification): array
    {
        return array_map(static function (array $group) use ($classification, $byClassification): string {
            $votes = array_count_values(array_map(static fn(int $licence): string => $byClassification($classification(
                $licence,
            )), $group['players']));
            arsort($votes);

            return (string) array_key_first($votes);
        }, $groups);
    }

    /**
     * The categories grown from the finals: one evening after the other joins the category most of its players
     * already played in, the clearest majority first; null if an evening shares no player with any.
     *
     * @param array<int, list<int>> $evenings
     * @param list<int> $finals
     *
     * @return ?list<array{players: list<int>, events: list<int>}>
     */
    private static function fromFinals(array $evenings, array $finals): ?array
    {
        $categoryOf = array_flip($finals);
        $open = array_values(array_diff(array_keys($evenings), $finals));

        while ([] !== $open) {
            $best = self::clearestEvening($evenings, $categoryOf, $open);

            if (null === $best) {
                return null;
            }

            $categoryOf[$best[0]] = $best[1];
            $open = array_values(array_diff($open, [$best[0]]));
        }

        $groups = array_fill(0, count($finals), ['players' => [], 'events' => []]);

        foreach ($categoryOf as $event => $index) {
            $groups[$index]['events'][] = $event;
            $groups[$index]['players'] = array_values(array_unique([
                ...$groups[$index]['players'],
                ...$evenings[$event],
            ]));
        }

        return $groups;
    }

    /**
     * Of the evenings not assigned yet, the one with the most players whose category is known (by the evenings
     * they played so far), with that category.
     *
     * @param array<int, list<int>> $evenings
     * @param array<int, int> $categoryOf event => category index of the evenings assigned so far
     * @param list<int> $open
     *
     * @return ?array{int, int} event, category index
     */
    private static function clearestEvening(array $evenings, array $categoryOf, array $open): ?array
    {
        $playerCategories = [];

        foreach ($categoryOf as $event => $index) {
            foreach ($evenings[$event] as $licence) {
                $playerCategories[$licence][$index] = ($playerCategories[$licence][$index] ?? 0) + 1;
            }
        }

        $best = null;

        foreach ($open as $event) {
            $votes = [];

            foreach ($evenings[$event] as $licence) {
                $categories = $playerCategories[$licence] ?? [];

                if ([] !== $categories) {
                    $index = array_keys($categories, max($categories), strict: true)[0];
                    $votes[$index] = ($votes[$index] ?? 0) + 1;
                }
            }

            if ([] !== $votes && (null === $best || max($votes) > $best[2])) {
                $best = [$event, array_keys($votes, max($votes), strict: true)[0], max($votes)];
            }
        }

        return null === $best ? null : [$best[0], $best[1]];
    }

    /**
     * Players connected by the evenings they shared, with their evenings.
     *
     * @param array<int, list<int>> $evenings
     *
     * @return list<array{players: list<int>, events: list<int>}>
     */
    private static function groups(array $evenings): array
    {
        $parent = [];
        $root = static function (int $licence) use (&$parent): int {
            $parent[$licence] ??= $licence;

            while ($parent[$licence] !== $licence) {
                $licence = $parent[$licence];
            }

            return $licence;
        };

        foreach ($evenings as $participants) {
            $first = $root($participants[0] ?? 0);

            foreach ($participants as $licence) {
                $parent[$root($licence)] = $first;
            }
        }

        $groups = [];

        foreach (array_keys($parent) as $licence) {
            $groups[$root($licence)]['players'][] = $licence;
        }

        foreach ($evenings as $event => $participants) {
            $groups[$root($participants[0] ?? 0)]['events'][] = $event;
        }

        return array_values(array_map(static fn(array $group): array => [
            'players' => $group['players'],
            'events' => $group['events'] ?? [],
        ], $groups));
    }
}
