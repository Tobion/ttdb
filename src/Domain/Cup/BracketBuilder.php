<?php

declare(strict_types=1);

namespace App\Domain\Cup;

/**
 * Shape of a seeded knockout bracket (SPEC §2.4): size = next power of two, standard seeding positions
 * (1 vs 16, 8 vs 9, …), so the top seeds meet as late as possible and get the byes (Freilos).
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
     * Seed numbers in bracket order: [1, 8, 4, 5, 2, 7, 3, 6] for 8 positions – neighbours play each
     * other in the first round.
     *
     * @return list<int>
     */
    public static function seedOrder(int $size): array
    {
        $order = [1, 2];

        while (count($order) < $size) {
            $next = [];
            $mirror = (2 * count($order)) + 1;

            foreach ($order as $seed) {
                $next[] = $seed;
                $next[] = $mirror - $seed;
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
