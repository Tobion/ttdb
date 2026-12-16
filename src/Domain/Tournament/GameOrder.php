<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * The pairings of a group of n players with their numbers: round robin by the circle method. The number
 * identifies the pairing (entered games are stored with it), so this numbering must never change; the order
 * the games are played in is the {@see FairGameOrder}.
 */
final class GameOrder
{
    /**
     * @return list<array{int, int}> pairs of positions (1…n), home first
     */
    public static function pairs(int $players): array
    {
        if ($players < 2) {
            return [];
        }

        // Odd counts: position 0 is the bye.
        $slots = range(1 === ($players % 2) ? 0 : 1, $players);
        $pairs = [];

        for ($round = 0; $round < (count($slots) - 1); ++$round) {
            $pairs = [...$pairs, ...self::round($slots, $round)];
            // Circle method: the first slot stays, the others rotate.
            $slots = [
                $slots[0],
                $slots[count($slots) - 1],
                ...array_slice($slots, offset: 1, length: count($slots) - 2),
            ];
        }

        return $pairs;
    }

    /**
     * @param list<int> $slots
     *
     * @return list<array{int, int}>
     */
    private static function round(array $slots, int $round): array
    {
        $pairs = [];
        $last = count($slots) - 1;

        for ($i = 0; $i < intdiv(count($slots), num2: 2); ++$i) {
            $a = $slots[$i];
            $b = $slots[$last - $i];

            if (0 !== $a && 0 !== $b) {
                // Alternate who is listed first.
                $pairs[] = 0 === (($round + $i) % 2) ? [min($a, $b), max($a, $b)] : [max($a, $b), min($a, $b)];
            }
        }

        return $pairs;
    }
}
