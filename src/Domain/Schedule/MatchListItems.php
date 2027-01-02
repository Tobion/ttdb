<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Domain\Tournament\TournamentScoring;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupEntry;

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
        $players = $group->byPosition();
        $ranks = [];

        // Once games are entered: the players in the order of the group table, with their ranks.
        if (!$group->games->isEmpty()) {
            $order = [];

            foreach ($this->scoring->groupTable($group) as $index => $standing) {
                $ranks[$standing->entry] = $standing->rank;
                $order[$standing->entry] = $index;
            }

            usort(
                $players,
                static fn(TournamentGroupEntry $a, TournamentGroupEntry $b): int => (
                    ($order[$a->entry->id->toRfc4122()] ?? PHP_INT_MAX)
                    <=> ($order[$b->entry->id->toRfc4122()] ?? PHP_INT_MAX)
                ),
            );
        }

        return new GroupListItem($group, $scheduledAt, $players, $ranks, TournamentScoring::isComplete($group));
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
