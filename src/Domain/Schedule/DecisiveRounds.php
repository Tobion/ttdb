<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

/**
 * Candidates for the last round of a half (SPEC §4 item 4): the decisive matches of seed neighbours
 * (1–2, 3–4, …), never a same-club pair (those play first). The bye (empty id) is the weakest seed.
 */
final class DecisiveRounds
{
    /**
     * Perfect matchings without same-club pairs, best first: seed neighbours (1–2, 3–4, …) cost least.
     *
     * @param list<string> $ids in seed order
     * @param array<string, int> $seeds
     * @param array<string, int> $clubRounds pair keys of same-club pairs
     *
     * @return list<list<array{string, string}>>
     */
    public static function candidates(array $ids, array $seeds, array $clubRounds): array
    {
        $matchings = self::matchings($ids, $clubRounds);
        $cost = static fn(array $matching): array => [
            array_sum(array_map(static fn(array $pair): int => ($seeds[$pair[0]] - $seeds[$pair[1]]) ** 2, $matching)),
            array_map(static fn(array $pair): int => abs($seeds[$pair[0]] - $seeds[$pair[1]]), $matching),
        ];
        usort($matchings, static fn(array $a, array $b): int => $cost($a) <=> $cost($b));

        return $matchings;
    }

    /**
     * All perfect matchings of the open teams that avoid the excluded pairs.
     *
     * @param list<string> $open
     * @param array<string, int> $excluded
     *
     * @return list<list<array{string, string}>>
     */
    private static function matchings(array $open, array $excluded): array
    {
        if ([] === $open) {
            return [[]];
        }

        $first = array_shift($open);
        $matchings = [];

        foreach ($open as $index => $partner) {
            if (array_key_exists(RoundFactorization::key($first, $partner), $excluded)) {
                continue;
            }

            $rest = $open;
            unset($rest[$index]);

            foreach (self::matchings(array_values($rest), $excluded) as $matching) {
                $matchings[] = [[$first, $partner], ...$matching];
            }
        }

        return $matchings;
    }
}
