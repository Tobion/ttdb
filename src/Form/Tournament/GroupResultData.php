<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\GroupResults;
use App\Entity\TournamentGroup;
use App\Form\Match\GameInputData;

/**
 * Result entry of a tournament group: the games in their order and the players' statuses.
 */
final class GroupResultData
{
    /** @var array<int, GameInputData> by game number */
    public array $games = [];

    /** @var array<string, EntryStatus> by entry id */
    public array $statuses = [];

    public static function forGroup(TournamentGroup $group): self
    {
        $data = new self();
        $entered = [];

        foreach ($group->games as $game) {
            $entered[$game->number] = GameInputData::fromGame($game);
        }

        foreach (GroupResults::order($group) as [$number]) {
            $data->games[$number] = $entered[$number] ?? new GameInputData();
        }

        foreach ($group->entries as $membership) {
            $data->statuses[$membership->entry->id->toRfc4122()] = $membership->status;
        }

        return $data;
    }
}
