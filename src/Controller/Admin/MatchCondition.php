<?php

declare(strict_types=1);

namespace App\Controller\Admin;

/**
 * Conditions of the match list filters ({@see MatchConditionFilter}).
 */
enum MatchCondition
{
    /** A lineup position or game player is "Unbekannter Spieler" (to be identified by the TK). */
    case UnknownPlayers;

    /** A photo of the paper scoresheet was saved with the report. */
    case Scoresheet;

    /** Dated in the past, but neither result nor forfeit nor cancelled. */
    case AwaitingResult;
}
