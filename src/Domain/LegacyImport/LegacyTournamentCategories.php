<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * The category of each ranking tournament evening of a legacy season (PLAN M16). The old app stored none, and
 * the classification ranges of the categories changed over the years. But a player stays in one category for
 * the whole season: players who met on an evening – directly or through others – form one category. With at
 * most as many such groups as categories, they are the categories, strongest (highest average classification)
 * first; more groups (a season cut short after its first round, 2020/21, or a running one) get the category
 * most of their players have by their classification.
 */
final class LegacyTournamentCategories
{
    /**
     * @param array<int, list<int>> $evenings event number => licence numbers of the participants
     * @param array<int, int> $classifications licence number => classification
     * @param list<string> $names category names, strongest first
     * @param \Closure(int): string $byClassification the category name of a classification
     *
     * @return array{array<int, string>, int} category name by event number, number of player groups
     */
    public static function of(array $evenings, array $classifications, array $names, \Closure $byClassification): array
    {
        $groups = self::groups($evenings);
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
