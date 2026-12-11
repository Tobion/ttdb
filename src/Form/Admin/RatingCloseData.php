<?php

declare(strict_types=1);

namespace App\Form\Admin;

/**
 * Closing a season's Elo ratings (SPEC §2.5).
 */
final class RatingCloseData
{
    /** Compute the next season's classifications from the Elo ranges (otherwise only freeze the ratings). */
    public bool $classify = true;
}
