<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Player\CurrentClassification;
use App\Domain\Tournament\CategoryAssigner;
use App\Domain\Tournament\CategoryAssignment;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\TournamentEntry;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\TournamentEntryRepository;
use App\Repository\TournamentGroupRepository;

/**
 * The TK's entries page of a tournament (SPEC §2.3): entries with club, classification and category,
 * the distribution of the classifications and how many entries each category's range would get.
 */
final readonly class TournamentEntriesView
{
    public function __construct(
        private TournamentEntryRepository $entries,
        private CategoryAssigner $assigner,
        private CurrentClassification $classifications,
        private PlayerRegistrationRepository $registrations,
        private TournamentGroupRepository $groups,
    ) {}

    /**
     * @return array{
     *     rows: list<array{entry: TournamentEntry, club: string, classification: ?int, suggested: ?Category, mismatch: bool, published: bool}>,
     *     distribution: array<int, int>,
     *     byRange: array<string, int>,
     *     drawn: bool
     * } distribution: classification => entries (descending); byRange: category id => entries its range covers;
     *   published: the entry is in a published group (cannot be withdrawn)
     */
    public function forTournament(Competition $tournament): array
    {
        $rows = [];
        $distribution = [];
        $byRange = [];
        $published = $this->groups->publishedEntryIds($tournament);

        $entries = $this->entries->findAllWithPlayers($tournament);
        $players = array_map(static fn(TournamentEntry $entry): Player => $entry->player, $entries);
        $classifications = $this->classifications->ofPlayers($players, $tournament->season);
        $registrations = $this->registrations->findForPlayers($players, $tournament->season);

        foreach ($entries as $entry) {
            $playerId = $entry->player->id->toRfc4122();
            $classification = ($classifications[$playerId] ?? null)?->value;
            $suggested = CategoryAssigner::categoryOf($tournament, $classification);
            $rows[] = [
                'entry' => $entry,
                'club' => ($registrations[$playerId] ?? null)->club->shortName ?? '–',
                'classification' => $classification,
                'suggested' => $suggested,
                'mismatch' =>
                    CategoryAssignment::Automatic === $entry->categoryAssignment && $suggested !== $entry->category,
                'published' => array_key_exists($entry->id->toRfc4122(), $published),
            ];

            if (null !== $classification) {
                $distribution[$classification] = ($distribution[$classification] ?? 0) + 1;
            }

            if (null !== $suggested) {
                $byRange[$suggested->id->toRfc4122()] = ($byRange[$suggested->id->toRfc4122()] ?? 0) + 1;
            }
        }

        krsort($distribution);
        usort(
            $rows,
            static fn(array $a, array $b): int => (
                [$b['classification'] ?? -1, $a['entry']->player->person->sortName] <=> [
                    $a['classification'] ?? -1,
                    $b['entry']->player->person->sortName,
                ]
            ),
        );

        return [
            'rows' => $rows,
            'distribution' => $distribution,
            'byRange' => $byRange,
            'drawn' => $this->assigner->isDrawn($tournament),
        ];
    }
}
