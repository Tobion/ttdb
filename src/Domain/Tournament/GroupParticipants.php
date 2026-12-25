<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Entity\AppUser;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupEntry;
use App\Repository\PlayerRegistrationRepository;

/**
 * The users who may enter the results of a tournament group (SPEC §2.3, §3): its players – the group leader is one of
 * them – and the admins of the clubs they are registered for in the season.
 */
final readonly class GroupParticipants
{
    public function __construct(
        private PlayerRegistrationRepository $registrations,
    ) {}

    public function include(TournamentGroup $group, AppUser $user): bool
    {
        $players = array_map(
            static fn(TournamentGroupEntry $membership): Player => $membership->entry->player,
            array_values($group->entries->toArray()),
        );

        if (array_any($players, static fn(Player $player): bool => $player->person->id->equals($user->person->id))) {
            return true;
        }

        if ($user->clubAdmins->isEmpty()) {
            return false;
        }

        return array_any(
            $this->registrations->findForPlayers($players, $group->round->competition->season),
            static fn(PlayerRegistration $registration): bool => $user->isAdminOf($registration->club),
        );
    }
}
