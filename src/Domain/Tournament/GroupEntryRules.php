<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Entity\TournamentGroup;

/**
 * Until when users enter and change the results of a tournament group, also partly (SPEC §2.3): while nothing is
 * entered; when not complete until the later of 24 hours after the date and 30 minutes after the first entry; once
 * complete 30 minutes after a user's save completed it. Afterwards (and always) the TK.
 */
final class GroupEntryRules
{
    /**
     * The deadline for users; null while nothing is entered (no deadline) or when complete without a user's
     * completion (closed, see {@see self::isOpen()}).
     */
    public static function deadline(TournamentGroup $group): ?\DateTimeImmutable
    {
        if (TournamentScoring::isComplete($group)) {
            return $group->completedAt?->modify(TournamentGroup::AMEND_PERIOD);
        }

        $live = $group->liveUntil();
        $first = $group->enteredAt?->modify(TournamentGroup::AMEND_PERIOD);

        if (null === $first || null === $live) {
            return $first ?? ($group->games->isEmpty() ? null : $live);
        }

        return max($live, $first);
    }

    public static function isOpen(TournamentGroup $group, \DateTimeImmutable $now): bool
    {
        if (self::isUntouched($group)) {
            return true;
        }

        $deadline = self::deadline($group);

        return null !== $deadline && $now < $deadline;
    }

    /**
     * Nothing entered yet (by a user or the TK): open, the first save starts the clock.
     */
    public static function isUntouched(TournamentGroup $group): bool
    {
        return null === $group->enteredAt && $group->games->isEmpty() && !TournamentScoring::isComplete($group);
    }
}
