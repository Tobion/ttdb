<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Entity\Venue;

/**
 * Proposes the dates of a half's rounds (SPEC §4 item 4): the rounds are spread evenly over the half's
 * weeks (first round in the first week, last round in the last); a match is on its venue's weekday at
 * the venue's default start time. If that evening is blocked, outside the half or the venue is full
 * (counting the other matches there), the match moves to the next week where it fits; if none fits, it
 * keeps the round's evening and the conflict shows in the preview. The proposals are added to the
 * occupancy as they are made.
 */
final class DateProposer
{
    /**
     * @param list<list<?Venue>> $rounds the venue of each of the half's matches, by round
     *
     * @return list<list<?\DateTimeImmutable>> the proposed date and time per match (null: no venue)
     */
    public static function propose(array $rounds, SchedulePeriod $period, VenueOccupancy $occupancy): array
    {
        $weeks = $period->weeks();
        $proposed = [];

        foreach ($rounds as $index => $matches) {
            $week = count($rounds) > 1 ? intdiv($index * (count($weeks) - 1), count($rounds) - 1) : 0;
            $dates = [];

            foreach ($matches as $venue) {
                $dates[] = self::place($venue, array_slice($weeks, $week), $period, $occupancy);
            }

            $proposed[] = $dates;
        }

        return $proposed;
    }

    /**
     * The evening of a venue in the week of the given day (for a match moved to another home venue).
     */
    public static function eveningInWeek(Venue $venue, \DateTimeImmutable $day): \DateTimeImmutable
    {
        return self::evening($venue, $day->setTime(hour: 0, minute: 0)->modify('monday this week'));
    }

    /**
     * @param list<\DateTimeImmutable> $weeks Mondays from the round's week on
     */
    private static function place(
        ?Venue $venue,
        array $weeks,
        SchedulePeriod $period,
        VenueOccupancy $occupancy,
    ): ?\DateTimeImmutable {
        if (null === $venue || [] === $weeks) {
            return null;
        }

        $chosen = null;

        foreach ($weeks as $monday) {
            $evening = self::evening($venue, $monday);

            if ($period->allows($evening) && $occupancy->hasRoom($venue, $evening)) {
                $chosen = $evening;

                break;
            }
        }

        // Nothing fits: the round's evening (the preview shows the conflict).
        $chosen ??= self::evening($venue, $weeks[0]);
        $occupancy->add($venue, $chosen);

        return $chosen;
    }

    private static function evening(Venue $venue, \DateTimeImmutable $monday): \DateTimeImmutable
    {
        return $monday->modify(sprintf('+%d days', $venue->weekday->isoNumber() - 1))->setTime(
            (int) $venue->defaultStartTime->format('G'),
            (int) $venue->defaultStartTime->format('i'),
        );
    }
}
