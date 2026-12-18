<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Entity\TournamentGroup;

/**
 * When users enter the results of a tournament group (SPEC §2.3): live – also partly and changing any game – until
 * 12 hours after the date while the group is not complete; afterwards only a group without any result, as a whole.
 * The 30 minutes after completing: {@see TournamentGroup::amendableUntil()}. The TK at any time.
 */
final class GroupEntryRules
{
    public static function isLive(TournamentGroup $group, \DateTimeImmutable $now): bool
    {
        $until = $group->liveUntil();

        return null !== $until && $now < $until && !TournamentScoring::isComplete($group);
    }

    /**
     * Users may enter results: live, or after the 12 hours a group without any result (all games at once).
     */
    public static function isOpen(TournamentGroup $group, \DateTimeImmutable $now): bool
    {
        return self::isLive($group, $now) || $group->games->isEmpty() && !TournamentScoring::isComplete($group);
    }
}
