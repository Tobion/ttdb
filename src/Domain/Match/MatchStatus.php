<?php

declare(strict_types=1);

namespace App\Domain\Match;

enum MatchStatus: string
{
    case Scheduled = 'scheduled';
    case Played = 'played';

    /** Scored 0:10 (or 0:5 in the cup) against the team at fault (WR 31/33), see {@see Forfeit}. */
    case Forfeit = 'forfeit';

    case Postponed = 'postponed';
    case Cancelled = 'cancelled';
}
