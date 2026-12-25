<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

enum ProposalStatus: string
{
    case Open = 'open';

    /** The other team accepted one of the dates. */
    case Accepted = 'accepted';

    /** None of the dates suits the other team. */
    case Declined = 'declined';

    /** Taken back by the proposing team. */
    case Withdrawn = 'withdrawn';

    /** Followed by a new proposal of either team. */
    case Replaced = 'replaced';

    /** No longer needed: date entered or set by the TK, result, cancellation or changed pairing. */
    case Ended = 'ended';
}
