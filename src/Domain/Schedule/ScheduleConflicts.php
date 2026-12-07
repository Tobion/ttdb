<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Domain\Match\MatchStatus;
use App\Entity\TeamMatch;

/**
 * The conflicts of scheduled matches (SPEC §4 item 4, never blocking): no date, outside its half, on a
 * blocked date, venue over capacity (counting all matches there that evening), a team playing twice
 * within 7 days.
 */
final class ScheduleConflicts
{
    /**
     * @param list<TeamMatch> $matches
     * @param array{SchedulePeriod, SchedulePeriod}|null $halves null: the league has no halves yet
     * @param VenueOccupancy $occupancy all matches at the venues
     *
     * @return array<string, list<ScheduleConflict>> by match id
     */
    public static function of(array $matches, ?array $halves, int $firstHalfRounds, VenueOccupancy $occupancy): array
    {
        $conflicts = [];
        $datesByTeam = [];

        foreach ($matches as $match) {
            $id = $match->id->toRfc4122();
            $found = self::ofMatch($match, $halves, $firstHalfRounds, $occupancy);

            if ([] !== $found) {
                $conflicts[$id] = $found;
            }

            foreach ([$match->homeTeam, $match->awayTeam] as $team) {
                if (!(null !== $team && null !== $match->scheduledAt)) {
                    continue;
                }

                $datesByTeam[$team->id->toRfc4122()][] = [$match->scheduledAt->setTime(hour: 0, minute: 0), $id];
            }
        }

        foreach ($datesByTeam as $dates) {
            usort($dates, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

            for ($i = 1; $i < count($dates); ++$i) {
                if ((int) $dates[$i - 1][0]->diff($dates[$i][0])->days >= 7) {
                    continue;
                }

                $conflicts[$dates[$i - 1][1]][] = ScheduleConflict::ShortRest;
                $conflicts[$dates[$i][1]][] = ScheduleConflict::ShortRest;
            }
        }

        return array_map(static fn(array $list): array => array_values(array_unique($list, SORT_REGULAR)), $conflicts);
    }

    /**
     * @param array{SchedulePeriod, SchedulePeriod}|null $halves
     *
     * @return list<ScheduleConflict>
     */
    private static function ofMatch(
        TeamMatch $match,
        ?array $halves,
        int $firstHalfRounds,
        VenueOccupancy $occupancy,
    ): array {
        $date = $match->scheduledAt;

        if (null === $date) {
            return [ScheduleConflict::NoDate];
        }

        $conflicts = [];

        if (null !== $halves) {
            $inFirstHalf = null === $match->scheduleRound
                ? !$halves[1]->contains($date)
                : $match->scheduleRound <= $firstHalfRounds;
            $period = $halves[$inFirstHalf ? 0 : 1];

            if (!$period->contains($date)) {
                $conflicts[] = ScheduleConflict::OutsidePeriod;
            }

            if ($period->isBlocked($date)) {
                $conflicts[] = ScheduleConflict::Blocked;
            }
        }

        $venue = $match->venue;

        if (null !== $venue && MatchStatus::Cancelled !== $match->status && $occupancy->isOverbooked($venue, $date)) {
            $conflicts[] = ScheduleConflict::VenueFull;
        }

        return $conflicts;
    }
}
