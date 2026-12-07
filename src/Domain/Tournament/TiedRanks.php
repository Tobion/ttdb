<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * Ranks of a list sorted by a comparison: equal items share the rank of the first of them (1, 2, 2, 4)
 * and are marked as tied.
 */
final class TiedRanks
{
    /**
     * @template T
     *
     * @param list<T> $items
     * @param \Closure(T, T): int $compare negative: the first ranks before the second
     *
     * @return list<array{item: T, rank: int, lastPlace: int, tied: bool}> sorted; lastPlace: the last place
     *                                                                     of the items sharing the rank
     */
    public static function of(array $items, \Closure $compare): array
    {
        usort($items, $compare);
        $ranked = [];

        $rank = 0;

        foreach ($items as $index => $item) {
            $tied = $index > 0 && 0 === $compare($items[$index - 1], $item);
            $rank = $tied ? $rank : $index + 1;
            $ranked[] = [
                'item' => $item,
                'rank' => $rank,
                'lastPlace' => $index + 1,
                'tied' => $tied,
            ];

            if ($tied) {
                // The whole level shares the last place and is tied.
                for ($back = $index - 1; $back >= 0 && $ranked[$back]['rank'] === $ranked[$index]['rank']; --$back) {
                    $ranked[$back]['lastPlace'] = $index + 1;
                    $ranked[$back]['tied'] = true;
                }
            }
        }

        return $ranked;
    }
}
