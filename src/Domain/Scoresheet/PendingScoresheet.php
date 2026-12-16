<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * A form prefilled from a photo that is not saved yet ({@see PendingScoresheets}).
 */
interface PendingScoresheet
{
    /** Temporary photo ({@see ScoresheetStorage}) */
    public ?string $photo { get; }

    /** Who uploaded it: the session survives a logout/login on a shared device */
    public ?string $userId { get; }
}
