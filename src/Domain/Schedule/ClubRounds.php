<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

/**
 * The rounds of same-club pairs in a group (SPEC §4 item 4): they play each other first. The bye (empty id)
 * belongs to no club.
 */
final class ClubRounds
{
    /**
     * Same-club pairs in the earliest possible rounds (2 teams of a club: round 1; 3 teams: rounds 1–3).
     *
     * @param list<string> $ids
     * @param array<string, string> $clubs
     *
     * @return array<string, int> pair key => round index
     */
    public static function of(array $ids, array $clubs): array
    {
        $rounds = [];
        $busy = [];

        foreach ($ids as $i => $a) {
            foreach (array_slice($ids, $i + 1) as $b) {
                if ('' === $a || '' === $b || $clubs[$a] !== $clubs[$b]) {
                    continue;
                }

                $round = 0;

                while (array_key_exists($a, $busy[$round] ?? []) || array_key_exists($b, $busy[$round] ?? [])) {
                    ++$round;
                }

                $rounds[RoundFactorization::key($a, $b)] = $round;
                $busy[$round][$a] = true;
                $busy[$round][$b] = true;
            }
        }

        return $rounds;
    }
}
