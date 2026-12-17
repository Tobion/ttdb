<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Repository\PlayerRegistrationRepository;

/**
 * The games of a group in the order they are played, in passes (SPEC §2.3), worked out from the players' clubs and
 * positions ({@see FairGameOrder}) whenever it is shown. A game's number identifies its pairing and is independent of this
 * order, so entered results always stay with their players.
 */
final readonly class GroupGameOrder
{
    public function __construct(
        private PlayerRegistrationRepository $registrations,
    ) {}

    /**
     * @param array<string, PlayerRegistration>|null $registrations the players' registrations of the season by
     *                                                              player id, if already loaded
     *
     * @return list<array{int, TournamentEntry, TournamentEntry}> [number, home entry, away entry]
     */
    public function of(TournamentGroup $group, ?array $registrations = null): array
    {
        return array_merge(...$this->passes($group, $registrations));
    }

    /**
     * The games by pass (Durchgang): everyone plays once per pass.
     *
     * @param array<string, PlayerRegistration>|null $registrations the players' registrations of the season by
     *                                                              player id, if already loaded
     *
     * @return list<list<array{int, TournamentEntry, TournamentEntry}>> [number, home entry, away entry]
     */
    public function passes(TournamentGroup $group, ?array $registrations = null): array
    {
        $byPair = [];

        foreach (GameOrder::pairs($group->entries->count()) as $index => [$home, $away]) {
            $byPair[min($home, $away)][max($home, $away)] = [
                $index + 1,
                $group->atPosition($home),
                $group->atPosition($away),
            ];
        }

        return array_map(static fn(array $pass): array => array_map(
            static fn(array $pair): array => $byPair[$pair[0]][$pair[1]],
            $pass,
        ), FairGameOrder::passes($this->clubs($group, $registrations)));
    }

    /**
     * @param array<string, PlayerRegistration>|null $registrations
     *
     * @return list<?string> club id of the player at each position
     */
    private function clubs(TournamentGroup $group, ?array $registrations): array
    {
        $players = array_map(static fn($membership): Player => $membership->entry->player, $group->byPosition());
        $registrations ??= $this->registrations->findForPlayers($players, $group->round->competition->season);

        return array_map(static fn(Player $player): ?string => ($registrations[$player->id->toRfc4122()] ?? null)
            ?->club
            ->id
            ->toRfc4122(), $players);
    }
}
