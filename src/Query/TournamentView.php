<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Player\CurrentClassification;
use App\Domain\Tournament\CumulativeStanding;
use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\GroupGameOrder;
use App\Domain\Tournament\GroupStanding;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\Game;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\TournamentEntryRepository;
use App\Repository\TournamentGroupRepository;

/**
 * The public tournament pages (SPEC §2.3): the overview (rounds, categories), a category (its rounds with
 * the published groups, the ranking over the regular rounds, the final) and a group (table and games).
 * Groups, games and clubs are loaded in batches.
 */
final readonly class TournamentView
{
    public function __construct(
        private TournamentScoring $scoring,
        private TournamentGroupRepository $groups,
        private TournamentEntryRepository $entries,
        private PlayerRegistrationRepository $registrations,
        private CurrentClassification $classifications,
        private GroupGameOrder $gameOrder,
    ) {}

    /**
     * @return array{
     *     rounds: list<TournamentRound>,
     *     categories: list<array{
     *         category: Category,
     *         players: int,
     *         podium: list<array{rank: int, entry: TournamentEntry, club: string}>
     *     }>
     * }
     */
    public function overview(Competition $tournament): array
    {
        $counts = $this->entries->countByCategory($tournament);

        return [
            'rounds' => $this->scoring->rounds($tournament),
            'categories' => array_map(fn(Category $category): array => [
                'category' => $category,
                'players' => $counts[$category->id->toRfc4122()] ?? 0,
                'podium' => $this->podium($tournament, $category),
            ], $tournament->categories->getValues()),
        ];
    }

    /**
     * The first three of the category's final, once it is published and all its games are entered (with
     * several final groups, as in 2008/09, the first one).
     *
     * @return list<array{rank: int, entry: TournamentEntry, club: string}>
     */
    private function podium(Competition $tournament, Category $category): array
    {
        $rounds = $this->scoring->rounds($tournament);
        $finalRound = end($rounds);

        if (false === $finalRound || !$this->scoring->isFinal($finalRound)) {
            return [];
        }

        $finals = array_filter(
            $this->groups->findByCategoryWithResults($category),
            static fn(TournamentGroup $group): bool => $group->round === $finalRound && $group->isPublished(),
        );
        usort($finals, static fn(TournamentGroup $a, TournamentGroup $b): int => strnatcmp($a->name, $b->name));
        $final = $finals[0] ?? null;

        if (null === $final || !TournamentScoring::isComplete($final) || $final->games->isEmpty()) {
            return [];
        }

        $entries = [];

        foreach ($final->entries as $membership) {
            $entries[$membership->entry->id->toRfc4122()] = $membership->entry;
        }

        $clubs = $this->clubs(array_values($entries));
        $podium = [];

        foreach ($this->scoring->groupTable($final) as $standing) {
            if (!(null !== $standing->rank && $standing->rank <= 3 && array_key_exists($standing->entry, $entries))) {
                continue;
            }

            $podium[] = [
                'rank' => $standing->rank,
                'entry' => $entries[$standing->entry],
                'club' => $clubs[$standing->entry] ?? '',
            ];
        }

        return $podium;
    }

    /**
     * @return array{
     *     rounds: list<array{round: TournamentRound, final: bool, groups: list<TournamentGroup>}>,
     *     standings: list<CumulativeStanding>,
     *     qualificationKnown: bool,
     *     final: ?list<GroupStanding>,
     *     entries: array<string, TournamentEntry>,
     *     clubs: array<string, string>
     * } clubs by entry id
     */
    public function category(Competition $tournament, Category $category): array
    {
        $groups = array_values(array_filter(
            $this->groups->findByCategoryWithResults($category),
            static fn(TournamentGroup $group): bool => $group->isPublished(),
        ));
        $rounds = [];
        $final = null;
        // The finalists are marked once every regular round is drawn, published and fully played.
        $regularRoundsComplete = true;

        foreach ($this->scoring->rounds($tournament) as $round) {
            $roundGroups = array_values(array_filter(
                $groups,
                static fn(TournamentGroup $group): bool => $group->round === $round,
            ));
            $isFinal = $this->scoring->isFinal($round);
            $rounds[] = ['round' => $round, 'final' => $isFinal, 'groups' => $roundGroups];

            if (!$isFinal) {
                $regularRoundsComplete =
                    $regularRoundsComplete
                    && [] !== $roundGroups
                    && array_all($roundGroups, TournamentScoring::isComplete(...));
            }

            if ($isFinal && [] !== $roundGroups) {
                $final = $this->scoring->groupTable($roundGroups[0]);
            }
        }

        $entries = [];

        foreach ($this->entries->findWithPlayers($tournament, $category) as $entry) {
            $entries[$entry->id->toRfc4122()] = $entry;
        }

        return [
            'rounds' => $rounds,
            'standings' => $this->scoring->standings($tournament, $category, $groups),
            'qualificationKnown' => $regularRoundsComplete,
            'final' => $final,
            'entries' => $entries,
            'clubs' => $this->clubs(array_values($entries)),
        ];
    }

    /**
     * @return array{
     *     table: list<GroupStanding>,
     *     complete: bool,
     *     games: list<array{number: int, home: TournamentEntry, away: TournamentEntry, game: ?Game}>,
     *     passes: list<list<array{number: int, home: TournamentEntry, away: TournamentEntry, game: ?Game}>>,
     *     entries: array<string, TournamentEntry>,
     *     clubs: array<string, string>,
     *     classifications: array<string, int>,
     *     statuses: array<string, EntryStatus>
     * }
     */
    public function group(TournamentGroup $group): array
    {
        $this->groups->loadDetails($group);
        $byNumber = [];

        foreach ($group->games as $game) {
            $byNumber[$game->number] = $game;
        }

        $entries = [];
        $statuses = [];

        foreach ($group->entries as $membership) {
            $id = $membership->entry->id->toRfc4122();
            $entries[$id] = $membership->entry;
            $statuses[$id] = $membership->status;
        }

        $registrations = $this->registrations->findForPlayers(
            array_values(array_map(static fn(TournamentEntry $entry): \App\Entity\Player => $entry->player, $entries)),
            $group->round->competition->season,
        );

        $passes = array_map(
            static fn(array $pass): array => array_map(static fn(array $item): array => [
                'number' => $item[0],
                'home' => $item[1],
                'away' => $item[2],
                'game' => $byNumber[$item[0]] ?? null,
            ], $pass),
            $this->gameOrder->passes($group, $registrations),
        );

        return [
            'table' => $this->scoring->groupTable($group),
            'complete' => TournamentScoring::isComplete($group),
            'games' => array_merge(...$passes),
            'passes' => $passes,
            'entries' => $entries,
            'clubs' => array_map(
                static fn(TournamentEntry $entry): string => (
                    ($registrations[$entry->player->id->toRfc4122()] ?? null)?->club->shortName ?? '–'
                ),
                $entries,
            ),
            'classifications' => $this->classifications($group, $entries),
            'statuses' => $statuses,
        ];
    }

    /**
     * The players' classifications on the day the group plays; today's while a draft has no date yet.
     *
     * @param array<string, TournamentEntry> $entries by entry id
     *
     * @return array<string, int> by entry id (players without classification left out)
     */
    private function classifications(TournamentGroup $group, array $entries): array
    {
        $byPlayer = $this->classifications->ofPlayers(
            array_values(array_map(static fn(TournamentEntry $entry): \App\Entity\Player => $entry->player, $entries)),
            $group->round->competition->season,
            $group->scheduledAt,
        );
        $values = [];

        foreach ($entries as $id => $entry) {
            $classification = $byPlayer[$entry->player->id->toRfc4122()] ?? null;

            if (null !== $classification) {
                $values[$id] = $classification->value;
            }
        }

        return $values;
    }

    /**
     * @param list<TournamentEntry> $entries
     *
     * @return array<string, string> club short name by entry id
     */
    private function clubs(array $entries): array
    {
        if ([] === $entries) {
            return [];
        }

        $byPlayer = $this->registrations->clubNamesOf(
            array_map(static fn(TournamentEntry $entry): \App\Entity\Player => $entry->player, $entries),
            $entries[0]->competition->season,
        );
        $clubs = [];

        foreach ($entries as $entry) {
            $clubs[$entry->id->toRfc4122()] = $byPlayer[$entry->player->id->toRfc4122()] ?? '–';
        }

        return $clubs;
    }
}
