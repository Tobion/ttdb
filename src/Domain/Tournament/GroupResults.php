<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Domain\Match\GameResult;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;

/**
 * Result entry of a tournament group (SPEC §2.3): the games by their number and the players' statuses.
 * The caller checks the permission ({@see GroupParticipants}, the TK corrects) and flushes.
 */
final class GroupResults
{
    /**
     * @param array<int, ?GameResult> $results by game number ({@see GameOrder}); null: emptied (an entered game is
     *                                          removed), missing: left as it is
     * @param array<string, EntryStatus> $statuses by entry id
     */
    public static function record(TournamentGroup $group, array $results, array $statuses): void
    {
        foreach ($group->entries as $membership) {
            $group->changeStatus(
                $membership->entry,
                $statuses[$membership->entry->id->toRfc4122()] ?? EntryStatus::Played,
            );
        }

        foreach (GameOrder::pairs($group->entries->count()) as $index => [$home, $away]) {
            if (!array_key_exists($index + 1, $results)) {
                continue;
            }

            $result = $results[$index + 1];

            if (null === $result) {
                $group->removeGame($index + 1);

                continue;
            }

            $group->recordGame($index + 1, $home, $away, $result);
        }
    }

    /**
     * The games of the group by number with their players: [number, home entry, away entry]. In the order they are
     * played: {@see GroupGameOrder}.
     *
     * @return list<array{int, TournamentEntry, TournamentEntry}>
     */
    public static function games(TournamentGroup $group): array
    {
        return array_map(
            static fn(int $index, array $pair): array => [
                $index + 1,
                $group->atPosition($pair[0]),
                $group->atPosition($pair[1]),
            ],
            array_keys(GameOrder::pairs($group->entries->count())),
            GameOrder::pairs($group->entries->count()),
        );
    }
}
