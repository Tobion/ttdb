<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Player\CurrentClassification;
use App\Domain\Tournament\CumulativeStanding;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\Category;
use App\Entity\Player;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\TournamentEntryRepository;
use App\Repository\TournamentGroupRepository;

/**
 * What the TK's draw page shows for a round and category: the groups with their players (club,
 * classification, points so far), the players not in any group of the round, the standings so far.
 */
final readonly class TournamentDrawView
{
    public function __construct(
        private TournamentGroupRepository $groups,
        private TournamentEntryRepository $entries,
        private TournamentScoring $scoring,
        private CurrentClassification $classifications,
        private PlayerRegistrationRepository $registrations,
    ) {}

    /**
     * @return array{
     *     groups: list<TournamentGroup>,
     *     unplaced: list<TournamentEntry>,
     *     info: array<string, array{club: string, classification: ?int, points: ?int, qualified: bool, tied: bool}>,
     *     published: bool,
     *     final: bool
     * }
     */
    public function forRound(TournamentRound $round, Category $category): array
    {
        $groups = $this->groups->findByRoundAndCategory($round, $category);
        $placed = [];

        foreach ($groups as $group) {
            foreach ($group->entries as $membership) {
                $placed[] = $membership->entry->id->toRfc4122();
            }
        }

        $standings = [];

        foreach ($this->scoring->standings($round->competition, $category) as $standing) {
            $standings[$standing->entry] = $standing;
        }

        $entries = $this->entries->findWithPlayers($round->competition, $category);
        $season = $round->competition->season;
        $players = array_map(static fn(TournamentEntry $entry): Player => $entry->player, $entries);
        $classifications = $this->classifications->ofPlayers($players, $season);
        $registrations = $this->registrations->findForPlayers($players, $season);
        $info = [];

        foreach ($entries as $entry) {
            $id = $entry->id->toRfc4122();
            $standing = $standings[$id] ?? null;
            $info[$id] = [
                'club' => ($registrations[$entry->player->id->toRfc4122()] ?? null)->club->shortName ?? '–',
                'classification' => ($classifications[$entry->player->id->toRfc4122()] ?? null)?->value,
                'points' => $standing instanceof CumulativeStanding ? $standing->points : null,
                'qualified' => $standing instanceof CumulativeStanding && $standing->qualified,
                'tied' => $standing instanceof CumulativeStanding && $standing->tied,
            ];
        }

        usort($entries, static fn(TournamentEntry $a, TournamentEntry $b): int => strcmp(
            $a->player->person->sortName,
            $b->player->person->sortName,
        ));

        return [
            'groups' => $groups,
            'unplaced' => array_values(array_filter(
                $entries,
                static fn(TournamentEntry $entry): bool => !in_array($entry->id->toRfc4122(), $placed, strict: true),
            )),
            'info' => $info,
            'published' => array_any($groups, static fn(TournamentGroup $group): bool => $group->isPublished()),
            'final' => $this->scoring->isFinal($round),
        ];
    }
}
