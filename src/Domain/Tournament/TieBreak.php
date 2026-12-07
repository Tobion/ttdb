<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * How two players level on wins are separated (SPEC §2.3).
 */
enum TieBreak
{
    /** Regular rounds: the game between them. */
    case HeadToHead;

    /** Final: set ratio, then ball ratio of the games among them (as for three and more). */
    case Ratios;
}
