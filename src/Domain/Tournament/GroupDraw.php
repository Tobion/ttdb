<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * Balanced groups of a round and category (SPEC §2.3): players sorted by strength are dealt in a zig-zag
 * over as few groups as possible with at most 6 players (sizes differing by at most one). Then players of
 * the same zig-zag row are swapped between groups where that reduces players of the same club and
 * opponents of earlier rounds in a group – the balance stays the same. Pure and deterministic.
 */
final class GroupDraw
{
    public const int MAX_GROUP_SIZE = 6;

    /**
     * @param list<DrawPlayer> $players
     *
     * @return list<list<string>> entry ids per group, strongest first
     */
    public static function draw(array $players): array
    {
        if ([] === $players) {
            return [];
        }

        usort(
            $players,
            static fn(DrawPlayer $a, DrawPlayer $b): int => [$b->strength, $a->entry] <=> [$a->strength, $b->entry],
        );
        $groupCount = max(1, (int) ceil(count($players) / self::MAX_GROUP_SIZE));
        $groups = array_fill(0, $groupCount, []);

        // Zig-zag: row 0 left to right, row 1 right to left, …
        foreach ($players as $index => $player) {
            $row = intdiv($index, $groupCount);
            $column = $index % $groupCount;
            $groups[0 === ($row % 2) ? $column : $groupCount - 1 - $column][$row] = $player;
        }

        $groups = self::avoidConflicts($groups);

        return array_map(static fn(array $group): array => array_values(array_map(
            static fn(DrawPlayer $player): string => $player->entry,
            $group,
        )), $groups);
    }

    /**
     * Number of same-club pairs and earlier-opponent pairs in a group.
     *
     * @param array<int, DrawPlayer> $group
     */
    public static function conflicts(array $group): int
    {
        $group = array_values($group);
        $conflicts = 0;

        foreach ($group as $i => $a) {
            foreach (array_slice($group, $i + 1) as $b) {
                $conflicts +=
                    ($a->club === $b->club ? 1 : 0) + (in_array($b->entry, $a->earlierOpponents, strict: true) ? 1 : 0);
            }
        }

        return $conflicts;
    }

    /**
     * Swaps players of the same row between two groups while that lowers the conflicts.
     *
     * @param list<array<int, DrawPlayer>> $groups by row
     *
     * @return list<array<int, DrawPlayer>>
     */
    private static function avoidConflicts(array $groups): array
    {
        for ($pass = 0; $pass < 20; ++$pass) {
            $improved = false;

            foreach (array_keys($groups) as $g) {
                foreach (array_keys($groups) as $h) {
                    if ($h <= $g) {
                        continue;
                    }

                    foreach (array_keys($groups[$g]) as $row) {
                        if (!array_key_exists($row, $groups[$h])) {
                            continue;
                        }

                        $before = self::conflicts($groups[$g]) + self::conflicts($groups[$h]);
                        $swappedG = [$row => $groups[$h][$row]] + $groups[$g];
                        $swappedH = [$row => $groups[$g][$row]] + $groups[$h];

                        if ((self::conflicts($swappedG) + self::conflicts($swappedH)) < $before) {
                            $groups[$g] = $swappedG;
                            $groups[$h] = $swappedH;
                            $improved = true;
                        }
                    }
                }
            }

            if (!$improved) {
                break;
            }
        }

        return array_map(static function (array $group): array {
            ksort($group);

            return $group;
        }, $groups);
    }
}
