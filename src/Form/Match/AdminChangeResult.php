<?php

declare(strict_types=1);

namespace App\Form\Match;

/**
 * Outcome of the TK section of the match edit page ({@see MatchAdminChanges}).
 */
enum AdminChangeResult
{
    /** Not applied (error on the form). */
    case Rejected;

    case Applied;

    /** Applied, but the cup winner couldn't be moved on: the next match already has a result. */
    case AppliedBracketUnchanged;
}
