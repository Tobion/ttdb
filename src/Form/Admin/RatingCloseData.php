<?php

declare(strict_types=1);

namespace App\Form\Admin;

/**
 * Closing a season's Elo ratings (SPEC §2.5).
 */
final class RatingCloseData
{
    /** Compute the next season's classifications from the Elo ranges. */
    public bool $classify = true;

    /** Freeze the ratings (all regions) up to the season's last day. */
    public bool $freeze = true;
}
