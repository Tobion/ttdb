<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * The ways to split the games of a round robin into passes in which every player plays once (the 1-factorizations of
 * the complete graph), for {@see FairGameOrder}. Players 1…n, n even – in an odd group player n stands for sitting out.
 * All splits up to 8 players (1 for 4, 6 for 6, 6240 for 8); beyond that (526 million for 10) only the circle method's.
 * They don't depend on the clubs, so they are worked out once per number of players.
 */
final class PassSplits
{
    private const int MAX_ALL = 8;

    /** @var array<int, array{list<list<array{int, int}>>, list<list<int>>}> by number of players */
    private static array $splits = [];

    /**
     * @return array{list<list<array{int, int}>>, list<list<int>>} the possible passes (pairs, the lower number first)
     *                                                             and the splits (indexes of their passes)
     */
    public static function of(int $players): array
    {
        return self::$splits[$players] ??= self::build($players);
    }

    /**
     * @return array{list<list<array{int, int}>>, list<list<int>>}
     */
    private static function build(int $players): array
    {
        if ($players > self::MAX_ALL) {
            $passes = self::circle($players);

            return [$passes, [array_keys($passes)]];
        }

        $passes = self::matchings(range(1, $players));

        return [$passes, self::splits($passes, $players)];
    }

    /**
     * All passes: the first player paired with each of the others, then the rest likewise.
     *
     * @param list<int> $players
     *
     * @return list<list<array{int, int}>>
     */
    private static function matchings(array $players): array
    {
        if ([] === $players) {
            return [[]];
        }

        $first = array_shift($players);
        $matchings = [];

        foreach ($players as $index => $partner) {
            $rest = $players;
            unset($rest[$index]);

            foreach (self::matchings(array_values($rest)) as $matching) {
                $matchings[] = [[$first, $partner], ...$matching];
            }
        }

        return $matchings;
    }

    /**
     * All splits into passes without a game twice: the k-th pass is the one with game 1–(k+1).
     *
     * @param list<list<array{int, int}>> $passes
     *
     * @return list<list<int>>
     */
    private static function splits(array $passes, int $players): array
    {
        $masks = [];
        $byPartnerOfFirst = [];

        foreach ($passes as $index => $pass) {
            $masks[] = array_sum(array_map(
                static fn(array $pair): int => 1 << ((($pair[0] - 1) * ($players - 1)) + $pair[1] - 2),
                $pass,
            ));
            $byPartnerOfFirst[$pass[0][1]][] = $index;
        }

        return iterator_to_array(self::extend($masks, $byPartnerOfFirst, 2, 0, []), preserve_keys: false);
    }

    /**
     * @param list<int> $masks the games of each pass as bits
     * @param array<int, list<int>> $byPartnerOfFirst
     * @param int $used the games of the split so far as bits
     * @param list<int> $split
     *
     * @return \Generator<int, list<int>>
     */
    private static function extend(
        array $masks,
        array $byPartnerOfFirst,
        int $partner,
        int $used,
        array $split,
    ): \Generator {
        $candidates = $byPartnerOfFirst[$partner] ?? null;

        if (null === $candidates) {
            yield $split;

            return;
        }

        foreach ($candidates as $pass) {
            if (0 !== ($masks[$pass] & $used)) {
                continue;
            }

            yield from self::extend($masks, $byPartnerOfFirst, $partner + 1, $used | $masks[$pass], [...$split, $pass]);
        }
    }

    /**
     * The passes of the circle method: the first player stays, the others rotate. Arranged as 1, 3, 5, …, 6, 4, 2 so that
     * one pass are the neighbours 1–2, 3–4, …
     *
     * @return list<list<array{int, int}>>
     */
    private static function circle(int $players): array
    {
        $passes = [];
        $slots = [...range(start: 1, end: $players - 1, step: 2), ...range(start: $players, end: 2, step: -2)];

        for ($pass = 1; $pass < $players; ++$pass) {
            $passes[] = array_map(
                static fn(int $i): array => [
                    min($slots[$i], $slots[$players - 1 - $i]),
                    max($slots[$i], $slots[$players - 1 - $i]),
                ],
                range(0, intdiv($players, num2: 2) - 1),
            );
            $slots = [$slots[0], $slots[$players - 1], ...array_slice($slots, offset: 1, length: $players - 2)];
        }

        return $passes;
    }
}
