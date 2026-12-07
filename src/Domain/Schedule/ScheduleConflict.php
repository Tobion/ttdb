<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

/**
 * Problems of a scheduled match shown in the TK's preview – never blocking (SPEC §4 item 4).
 */
enum ScheduleConflict: string
{
    case NoDate = 'no_date';
    case OutsidePeriod = 'outside_period';
    case Blocked = 'blocked';
    case VenueFull = 'venue_full';
    /** A team plays twice within 7 days. */
    case ShortRest = 'short_rest';
}
