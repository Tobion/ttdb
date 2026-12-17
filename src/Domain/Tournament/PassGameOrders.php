<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * The orders the games of a pass may be played in ({@see FairGameOrder}): the games of the same club first, the given
 * games at the end. Only the first and the last game matter for the next and previous pass, so per first and last
 * game the order closest to the preferred one – same club, then far apart in strength first, the weaker pair first.
 */
final class PassGameOrders
{
    /** @var array<string, list<array{non-empty-list<array{int, int}>, int}>> */
    private array $orders = [];

    public function __construct(
        private readonly GroupPairs $pairs,
    ) {}

    /**
     * @param list<array{int, int}> $games
     * @param list<array{int, int}> $atEnd games to keep at the end of the pass if it has them (the neighbours in the
     *                                     final pass), in their preferred order
     *
     * @return list<array{non-empty-list<array{int, int}>, int}> the games in order and their swaps from the preferred
     *                                                          order
     */
    public function of(array $games, array $atEnd): array
    {
        $key = implode(' ', array_map(static fn(array $pair): string => implode('-', $pair), [...$games, ...$atEnd]));

        return $this->orders[$key . '|' . count($atEnd)] ??= $this->orders($games, $atEnd);
    }

    /**
     * @param list<array{int, int}> $games
     * @param list<array{int, int}> $atEnd
     *
     * @return list<array{non-empty-list<array{int, int}>, int}>
     */
    private function orders(array $games, array $atEnd): array
    {
        usort($games, fn(array $a, array $b): int => $this->preference($a) <=> $this->preference($b));
        $atEnd = array_values(array_filter($games, static fn(array $pair): bool => in_array(
            $pair,
            $atEnd,
            strict: true,
        )));
        $orders = [];

        foreach (self::permutations(array_keys($games)) as $permutation) {
            $order = array_map(static fn(int $index): array => $games[$index], $permutation);

            if ([] === $order || !$this->allowed($order, $atEnd)) {
                continue;
            }

            $ends = implode('-', [...$order[0], ...$order[count($order) - 1]]);
            $swaps = self::inversions($permutation);

            if ($swaps < ($orders[$ends][1] ?? PHP_INT_MAX)) {
                $orders[$ends] = [$order, $swaps];
            }
        }

        return array_values($orders);
    }

    /**
     * @param array{int, int} $pair
     *
     * @return list<int>
     */
    private function preference(array $pair): array
    {
        return [$this->pairs->sameClub($pair) ? 0 : 1, $this->pairs->closeness($pair), -$pair[0]];
    }

    /**
     * @param non-empty-list<array{int, int}> $order
     * @param list<array{int, int}> $atEnd
     */
    private function allowed(array $order, array $atEnd): bool
    {
        $others = array_map(fn(array $pair): int => $this->pairs->sameClub($pair) ? 0 : 1, $order);
        $sameClubFirst = $others;
        sort($sameClubFirst);

        return $others === $sameClubFirst && ([] === $atEnd || array_slice($order, -count($atEnd)) === $atEnd);
    }

    /**
     * @param list<int> $items
     *
     * @return list<list<int>>
     */
    private static function permutations(array $items): array
    {
        if (count($items) <= 1) {
            return [$items];
        }

        $permutations = [];

        foreach ($items as $index => $item) {
            $rest = $items;
            unset($rest[$index]);

            foreach (self::permutations(array_values($rest)) as $permutation) {
                $permutations[] = [$item, ...$permutation];
            }
        }

        return $permutations;
    }

    /**
     * @param list<int> $permutation
     */
    private static function inversions(array $permutation): int
    {
        $inversions = 0;

        foreach ($permutation as $i => $a) {
            foreach (array_slice($permutation, $i + 1) as $b) {
                $inversions += (int) ($a > $b);
            }
        }

        return $inversions;
    }
}
