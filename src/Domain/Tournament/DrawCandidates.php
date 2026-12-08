<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Domain\Player\CurrentClassification;
use App\Entity\Category;
use App\Entity\Player;
use App\Entity\TournamentEntry;
use App\Entity\TournamentRound;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\TournamentEntryRepository;
use App\Repository\TournamentGroupRepository;

/**
 * The players of a round and category as the group draw sees them (SPEC §2.3): regular rounds all
 * entries with their strength (classification in the first round, points so far later), the final the
 * qualified; with their club and the opponents of earlier rounds.
 */
final readonly class DrawCandidates
{
    public function __construct(
        private TournamentEntryRepository $entries,
        private TournamentGroupRepository $groups,
        private TournamentScoring $scoring,
        private CurrentClassification $classifications,
        private PlayerRegistrationRepository $registrations,
    ) {}

    /**
     * @return list<DrawPlayer>
     */
    public function of(TournamentRound $round, Category $category): array
    {
        $tournament = $round->competition;
        $final = $this->scoring->isFinal($round);
        $standings = [];

        foreach ($this->scoring->standings($tournament, $category) as $standing) {
            $standings[$standing->entry] = $standing;
        }

        $opponents = $this->earlierOpponents($round, $category);
        $players = [];

        $entries = $this->entries->findWithPlayers($tournament, $category);
        $entryPlayers = array_map(static fn(TournamentEntry $entry): Player => $entry->player, $entries);
        $classifications = $this->classifications->ofPlayers($entryPlayers, $tournament->season);
        $registrations = $this->registrations->findForPlayers($entryPlayers, $tournament->season);

        foreach ($entries as $entry) {
            $id = $entry->id->toRfc4122();
            $standing = $standings[$id] ?? null;

            if ($final && !(true === $standing?->qualified)) {
                continue;
            }

            $playerId = $entry->player->id->toRfc4122();
            $classification = ($classifications[$playerId] ?? null)->value ?? 0;
            $players[] = new DrawPlayer(
                $id,
                ($registrations[$playerId] ?? null)?->club->id->toRfc4122() ?? $id,
                // Points so far first, the classification only between equal points.
                ($standing->points ?? 0) + ($classification / 100),
                $opponents[$id] ?? [],
            );
        }

        return $players;
    }

    /**
     * Entries met in the groups of earlier rounds, by entry id.
     *
     * @return array<string, list<string>>
     */
    private function earlierOpponents(TournamentRound $round, Category $category): array
    {
        $opponents = [];

        foreach ($this->scoring->rounds($round->competition) as $earlier) {
            if ($earlier->number >= $round->number) {
                continue;
            }

            foreach ($this->groups->findByRoundAndCategory($earlier, $category) as $group) {
                $ids = array_map(static fn($membership): string => $membership
                    ->entry
                    ->id
                    ->toRfc4122(), $group->entries->toArray());

                foreach ($ids as $id) {
                    $opponents[$id] = [...($opponents[$id] ?? []), ...array_values(array_diff($ids, [$id]))];
                }
            }
        }

        return $opponents;
    }
}
