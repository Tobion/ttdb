<?php

declare(strict_types=1);

namespace App\Domain\Player;

enum RegistrationStatus: string
{
    /** Entered by the club (a club admin), not yet eligible. */
    case Pending = 'pending';

    /** Confirmed by the TK; the player has a licence number and is eligible (WR 29.1). */
    case Confirmed = 'confirmed';
}
