<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * How the category of a tournament entry was set (SPEC §2.3).
 */
enum CategoryAssignment: string
{
    /** By the categories' classification ranges (on registration or by the TK's button). */
    case Automatic = 'automatic';

    /** Moved by the TK: kept when the categories are assigned by classification again. */
    case Manual = 'manual';
}
