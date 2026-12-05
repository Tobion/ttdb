<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

enum ScoresheetStatus: string
{
    /** Read by Claude; the form was prefilled. */
    case Recognized = 'recognized';

    /** Stored, but the recognition failed (API error, refusal, unusable answer). */
    case Failed = 'failed';
}
