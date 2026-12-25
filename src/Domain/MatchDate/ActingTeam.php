<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

use App\Entity\AppUser;
use App\Entity\Team;
use App\Entity\TeamMatch;

/**
 * For which team of a match a user proposes dates: the one they play in or captain, else the one whose club they administer (both
 * teams of the same club: the home team). Null for everybody else, also the TK, which sets the date directly.
 */
final class ActingTeam
{
    public static function of(TeamMatch $match, AppUser $user): ?Team
    {
        $teams = array_filter([$match->homeTeam, $match->awayTeam]);

        return (
            array_find($teams, static fn(
                Team $team,
            ): bool => $team->hasMember($user->person)) ?? array_find($teams, static fn(
                Team $team,
            ): bool => $user->isAdminOf($team->club))
        );
    }
}
