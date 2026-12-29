<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Domain\Tournament\GroupStanding;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;

/**
 * Rows of the match lists with league and cup matches and tournament groups (home page, season schedule).
 */
final readonly class MatchListItems
{
    public function __construct(
        private TournamentScoring $scoring,
    ) {}

    /**
     * @param TournamentGroup $group scheduled, with its players and games loaded
     */
    public function ofGroup(TournamentGroup $group): GroupListItem
    {
        $scheduledAt = $group->scheduledAt ?? throw new \LogicException('Only scheduled groups are listed.');
        $winners = [];

        if (!$group->games->isEmpty()) {
            $first = array_map(
                static fn(GroupStanding $standing): string => $standing->entry,
                array_filter($this->scoring->groupTable($group), static fn(GroupStanding $s): bool => 1 === $s->rank),
            );

            foreach ($group->byPosition() as $membership) {
                if (!in_array($membership->entry->id->toRfc4122(), $first, strict: true)) {
                    continue;
                }

                $winners[] = $membership->entry;
            }
        }

        return new GroupListItem(
            $group,
            $scheduledAt,
            $group->byPosition(),
            $winners,
            TournamentScoring::isComplete($group),
        );
    }

    /**
     * @param list<TeamMatch|GroupListItem> $items
     *
     * @return list<TeamMatch|GroupListItem> oldest first, matches without date last
     */
    public static function byDate(array $items): array
    {
        usort(
            $items,
            static fn(TeamMatch|GroupListItem $a, TeamMatch|GroupListItem $b): int => (
                [null === $a->scheduledAt, $a->scheduledAt] <=> [null === $b->scheduledAt, $b->scheduledAt]
            ),
        );

        return $items;
    }
}
