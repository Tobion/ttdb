<?php

declare(strict_types=1);

namespace App\Domain\Match;

enum GameStatus: string
{
    case Played = 'played';

    /** Won without playing (e.g. a player did not appear, WR 14.2): counts as 3:0 sets, no ball points. */
    case Walkover = 'walkover';

    /** Not played at all (both teams with only two players, WR 14.2): counts for nobody. */
    case NotPlayed = 'not_played';
}
