<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * Ranking of a category over the regular rounds (SPEC §2.3): sum of the points; level → set ratio, then
 * ball ratio over all counted games of these rounds; still level → lot (marked). The best 6 qualify for
 * the final – players level across the qualification line don't (yet): the TK decides by lot when
 * drawing the final.
 */
final class TournamentStandings
{
    /**
     * @param array<int, list<GroupStanding>> $rounds the group tables of the regular rounds by round number
     *
     * @return list<CumulativeStanding>
     */
    public static function rank(array $rounds): array
    {
        [$points, $roundPoints, $records] = self::sum($rounds);
        $compare = static function (string $a, string $b) use ($points, $records): int {
            $byPoints = $points[$b] <=> $points[$a];

            return 0 !== $byPoints ? $byPoints : RankingRecord::compareRatios($records[$a], $records[$b]);
        };

        return array_map(
            static fn(array $ranked): CumulativeStanding => new CumulativeStanding(
                $ranked['item'],
                $ranked['rank'],
                $points[$ranked['item']],
                $roundPoints[$ranked['item']],
                $records[$ranked['item']],
                $ranked['lastPlace'] <= TournamentRule::FINALISTS,
                $ranked['tied'],
            ),
            TiedRanks::of(array_map(strval(...), array_keys($points)), $compare),
        );
    }

    /**
     * @param array<int, list<GroupStanding>> $rounds
     *
     * @return array{array<string, int>, array<string, array<int, ?int>>, array<string, RankingRecord>}
     */
    private static function sum(array $rounds): array
    {
        $points = [];
        $roundPoints = [];
        $records = [];

        foreach ($rounds as $number => $standings) {
            foreach ($standings as $standing) {
                $entry = $standing->entry;
                $points[$entry] = ($points[$entry] ?? 0) + $standing->points;
                $roundPoints[$entry][$number] = null === $standing->rank ? null : $standing->points;
                $records[$entry] = ($records[$entry] ?? new RankingRecord())->plus(
                    null === $standing->rank ? new RankingRecord() : $standing->record,
                );
            }
        }

        return [$points, $roundPoints, $records];
    }
}
