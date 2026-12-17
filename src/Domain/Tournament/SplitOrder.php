<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * The best order of the passes of a split and of the games within them ({@see FairGameOrder}): passes with the same
 * key may swap places, the games of a pass may be reordered ({@see PassGameOrders}). Dynamic programming over the
 * passes placed and the last game; the cost [repeats, −closeness, swaps from the preferred order within the passes]
 * adds up along the way.
 */
final readonly class SplitOrder
{
    public function __construct(
        private GroupPairs $pairs,
        private PassGameOrders $orders,
    ) {}

    /**
     * @param non-empty-list<PossiblePass> $split sorted by key and closeness
     *
     * @return array{list<int>, list<non-empty-list<array{int, int}>>} cost and the games of each pass
     */
    public function best(array $split): array
    {
        /** @var array<int, array<string, array{list<int>, list<int>, list<non-empty-list<array{int, int}>>}>> $states */
        $states = [0 => ['' => [[0, 0, 0], [], []]]];

        foreach ($split as $position => $sortedPass) {
            $atEnd = $position === (count($split) - 1) ? $this->pairs->neighbours : [];
            $next = [];

            foreach ($split as $bit => $pass) {
                if ($pass->key !== $sortedPass->key) {
                    continue;
                }

                foreach ($this->orders->of($pass->games, $atEnd) as [$games, $swaps]) {
                    $next = self::extend($next, $states, $bit, $games, [-($position + 1) * $pass->closeness, $swaps]);
                }
            }

            $states = $next;
        }

        $final = array_merge(...array_values(array_map(array_values(...), $states)));
        usort($final, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        return [$final[0][0], $final[0][2]];
    }

    /**
     * Adds a pass (in one order) to every state that has not placed it yet; per passes placed and last game the
     * cheapest state is kept.
     *
     * @param array<int, array<string, array{list<int>, list<int>, list<non-empty-list<array{int, int}>>}>> $next
     * @param array<int, array<string, array{list<int>, list<int>, list<non-empty-list<array{int, int}>>}>> $states
     * @param non-empty-list<array{int, int}> $games
     * @param array{int, int} $cost −closeness and swaps of the pass
     *
     * @return array<int, array<string, array{list<int>, list<int>, list<non-empty-list<array{int, int}>>}>>
     */
    private static function extend(array $next, array $states, int $bit, array $games, array $cost): array
    {
        $last = $games[count($games) - 1];
        $slot = implode('-', $last);

        foreach ($states as $placed => $byLast) {
            if (0 !== ($placed & (1 << $bit))) {
                continue;
            }

            $mask = $placed | (1 << $bit);

            foreach ($byLast as [$total, $previous, $passes]) {
                $total = [
                    $total[0] + count(array_intersect($games[0], $previous)),
                    $total[1] + $cost[0],
                    $total[2] + $cost[1],
                ];
                $current = $next[$mask][$slot] ?? null;

                if (null === $current || $total < $current[0]) {
                    $next[$mask][$slot] = [$total, $last, [...$passes, $games]];
                }
            }
        }

        return $next;
    }
}
