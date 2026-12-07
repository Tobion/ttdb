<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * A player's status in a group of a round (SPEC §2.3): anything but "played" annuls the player's games of
 * the round – shown, but counted for nobody, and no points for the round.
 */
enum EntryStatus: string
{
    case Played = 'played';

    /** Excused (Abmeldung). */
    case Excused = 'excused';

    /** More than 15 minutes late. */
    case Disqualified = 'disqualified';

    /** Gave up the remaining games. */
    case Forfeited = 'forfeited';

    public function counts(): bool
    {
        return self::Played === $this;
    }
}
