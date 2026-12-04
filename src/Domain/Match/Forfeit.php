<?php

declare(strict_types=1);

namespace App\Domain\Match;

/**
 * Which team lost a match by forfeit (WR 31/33). Both teams can be at fault (e.g. neither appeared).
 */
enum Forfeit: string
{
    case Home = 'home';
    case Away = 'away';
    case Both = 'both';
}
