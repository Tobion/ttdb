<?php

declare(strict_types=1);

namespace App\Domain\Cup;

/**
 * Shape of a seeded knockout bracket (SPEC §2.4): size = next power of two, standard seeding positions
 * (1 vs 16, 8 vs 9, … from the top, 2 vs 15 at the bottom), so the top seeds meet as late as possible and get the byes (Freilos).
 */
final class BracketBuilder
{
    /**
     * Number of bracket positions for the given number of teams (at least 2).
     */
    public static function size(int $teams): int
    {
        $size = 2;

        while ($size < $teams) {
            $size *= 2;
        }

        return $size;
    }

    public static function rounds(int $teams): int
    {
        return (int) log(self::size($teams), base: 2);
    }

    /**
     * Seed numbers in bracket order from top to bottom: [1, 8, 5, 4, 3, 6, 7, 2] for 8 positions – neighbours
     * play each other in the first round, seed 1 is at the top and seed 2 at the bottom, so the top seeds
     * meet as late as possible (1 and 2 in the final, 1 and 4 / 2 and 3 in the semi-finals).
     *
     * @return list<int>
     */
    public static function seedOrder(int $size): array
    {
        $order = [1, 2];

        while (count($order) < $size) {
            $next = [];
            $mirror = (2 * count($order)) + 1;

            // Each seed gets its opponent; every other pairing is flipped so the halves mirror each other.
            foreach ($order as $index => $seed) {
                array_push($next, ...0 === ($index % 2) ? [$seed, $mirror - $seed] : [$mirror - $seed, $seed]);
            }

            $order = $next;
        }

        return $order;
    }

    /**
     * First-round pairings by slot: [upper seed, lower seed]; lower seed null = bye for the upper seed.
     *
     * @return list<array{int, ?int}>
     */
    public static function firstRound(int $teams): array
    {
        $pairs = [];

        foreach (array_chunk(self::seedOrder(self::size($teams)), length: 2) as [$a, $b]) {
            $upper = min($a, $b);
            $lower = max($a, $b);
            $pairs[] = [$upper, $lower <= $teams ? $lower : null];
        }

        return $pairs;
    }

    /**
     * First-round slot of each seed (a seed with a bye included).
     *
     * @return array<int, int> seed => slot
     */
    public static function firstRoundSlots(int $teams): array
    {
        $slots = [];

        foreach (self::firstRound($teams) as $slot => [$upper, $lower]) {
            $slots[$upper] = $slot;
            $slots[$lower ?? 0] = $slot;
        }

        unset($slots[0]);

        return $slots;
    }

    /**
     * Slot of the match a winner advances to, and whether it comes from the upper half of that pairing.
     *
     * @return array{int, bool}
     */
    public static function nextSlot(int $slot): array
    {
        return [intdiv($slot, num2: 2), 0 === ($slot % 2)];
    }
}
