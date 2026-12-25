<?php

declare(strict_types=1);

namespace App\Domain\Match;

use App\Domain\MatchDate\ActingTeam;
use App\Entity\AppUser;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\PlayerRegistrationRepository;

/**
 * The users who may enter the report of a match (SPEC §3): the two teams with their captains, the admins of their clubs
 * ({@see ActingTeam}) and everybody registered as a player of one of the clubs – they can all play as substitutes.
 */
final readonly class MatchParticipants
{
    public function __construct(
        private PlayerRegistrationRepository $registrations,
    ) {}

    public function include(TeamMatch $match, AppUser $user): bool
    {
        if (null !== ActingTeam::of($match, $user)) {
            return true;
        }

        $clubs = array_map(
            static fn(Team $team) => $team->club,
            array_values(array_filter([
                $match->homeTeam,
                $match->awayTeam,
            ])),
        );

        return $this->registrations->isRegisteredForOneOf($user->person, $clubs, $match->competition->season);
    }
}
