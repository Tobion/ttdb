<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Match\GameResult;
use App\Domain\Match\InvalidScore;
use App\Domain\Tournament\CategoryAssignment;
use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\GameOrder;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use Doctrine\ORM\EntityManagerInterface;

/**
 * One ranking tournament evening of a legacy season (PLAN M16) as a group: its players (entered into the
 * tournament on their first evening) and games, see {@see TournamentImport}.
 */
final readonly class TournamentGroupImport
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    public function import(
        SeasonImport $import,
        TournamentRound $round,
        Category $category,
        string $name,
        LegacyEvening $evening,
    ): void {
        $group = new TournamentGroup($round, $category, $name);
        $this->entityManager->persist($group);
        $positions = [];

        foreach ($evening->participants as $licence) {
            if (!array_key_exists($licence, $import->tournamentEntries)) {
                $import->tournamentEntries[$licence] = $this->entry($import, $round->competition, $category, $licence);
            }

            $entry = $import->tournamentEntries[$licence];

            if (null === $entry || $entry->category !== $category) {
                $import->report->note(sprintf(
                    'RLT evening %d: player skipped (other category or unknown).',
                    $evening->event,
                ));

                continue;
            }

            $group->add($entry);
            $positions[$licence] = count($positions) + 1;
        }

        $group->schedule($import->eventStart($evening->event), null, null);
        $group->publish($import->season->startsOn);
        $this->games($import, $group, $evening->event, $positions);
        $this->absentees($import, $group, $evening->event);
        $import->report->count('RLT groups');
    }

    private function entry(
        SeasonImport $import,
        Competition $tournament,
        Category $category,
        int $licence,
    ): ?TournamentEntry {
        $player = $import->players[$licence] ?? null;

        if (null === $player) {
            return null;
        }

        $entry = new TournamentEntry($tournament, $player, $import->season->startsOn, null);
        $byClassification = TournamentImport::categoryName($import->classifications[$licence] ?? 0) === $category->name;
        $entry->assignCategory(
            $category,
            $byClassification ? CategoryAssignment::Automatic : CategoryAssignment::Manual,
        );
        $this->entityManager->persist($entry);
        $import->report->count('RLT entries');

        return $entry;
    }

    /**
     * The old app stored only played games and no attendance: a participant without a single game on an evening
     * that was played did not come – excused, so the group is complete and its points are awarded. Evenings
     * without any result yet (not played) stay as they are.
     */
    private function absentees(SeasonImport $import, TournamentGroup $group, int $event): void
    {
        $stored = $import->games($event);

        if ([] === $stored) {
            return;
        }

        $played = array_merge(...array_map(static fn(LegacyGame $game): array => [
            ...$game->home,
            ...$game->away,
        ], $stored));

        foreach ($group->entries as $membership) {
            if (in_array($membership->entry->player->licenceNumber, $played, strict: true)) {
                continue;
            }

            $group->changeStatus($membership->entry, EntryStatus::Excused);
            $import->report->count('RLT absent players');
        }

        if (!TournamentScoring::isComplete($group)) {
            $import->report->note(sprintf('RLT evening %d: games between players who came are missing.', $event));
        }
    }

    /**
     * @param array<int, int> $positions licence number => position in the group
     */
    private function games(SeasonImport $import, TournamentGroup $group, int $event, array $positions): void
    {
        $pairs = GameOrder::pairs(count($positions));

        foreach ($import->games($event) as $game) {
            $home = $positions[$game->home[0]] ?? null;
            $away = $positions[$game->away[0]] ?? null;

            if (null === $home || null === $away) {
                $import->report->note(sprintf('RLT evening %d: game of players not in the group skipped.', $event));

                continue;
            }

            // The old app stored a game in either direction; the group's game order decides who is home.
            $number = array_search([$home, $away], $pairs, strict: true);
            $swapped = false === $number;
            $number = $swapped ? array_search([$away, $home], $pairs, strict: true) : $number;

            if (false === $number) {
                $import->report->note(sprintf('RLT evening %d: game not in the game order skipped.', $event));

                continue;
            }

            try {
                $group->recordGame(
                    $number + 1,
                    $swapped ? $away : $home,
                    $swapped ? $home : $away,
                    $swapped
                        ? GameResult::fromSetCount($game->awaySets, $game->homeSets, 3)
                        : GameResult::fromSetCount($game->homeSets, $game->awaySets, 3),
                );
            } catch (InvalidScore) {
                $import->report->note(sprintf('RLT evening %d: game with invalid set count skipped.', $event));

                continue;
            }

            $import->report->count('RLT games');
        }
    }
}
