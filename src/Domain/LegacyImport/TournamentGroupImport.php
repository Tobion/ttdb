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
use App\Entity\Game;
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
    ): TournamentGroup {
        $group = new TournamentGroup($round, $category, $name);
        $this->entityManager->persist($group);
        $positions = [];

        foreach ($evening->participants as $licence) {
            // A player who changed category is entered where they played most, not on this evening.
            if (($import->tournamentCategoryOf[$licence] ?? $category->name) !== $category->name) {
                $import->report->note(sprintf(
                    'RLT evening %d: player %d skipped (played most evenings in another category).',
                    $evening->event,
                    $licence,
                ));

                continue;
            }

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

        $date = $import->eventStart($evening->event);

        if (null === $date) {
            // A published group needs a date: the first day of the round's week.
            $date = $round->weekFrom;
            $import->report->note(sprintf('RLT evening %d: no date, dated to the round\'s week.', $evening->event));
        }

        $group->schedule($date, null, null);
        $group->publish($import->season->startsOn);
        $this->games($import, $group, $evening->event, $positions);
        $this->absentees($import, $group, $evening->event);
        $import->report->count('RLT groups');

        return $group;
    }

    /**
     * A played evening whose games between players who came are not all stored: its points are not awarded.
     */
    public static function noteMissingGames(SeasonImport $import, TournamentGroup $group, int $event): void
    {
        if ([] !== $import->games($event) && !TournamentScoring::isComplete($group)) {
            $import->report->note(sprintf('RLT evening %d: games between players who came are missing.', $event));
        }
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
    }

    /**
     * A final that was played but not to the end (2022/23, Kategorie 3: the last round dropped for lack of
     * time): its missing games between players who came were not played – the final counts as finished.
     */
    public static function cutShort(SeasonImport $import, TournamentGroup $group, int $event): void
    {
        if ([] === $group->games->toArray() || TournamentScoring::isComplete($group)) {
            return;
        }

        $entered = array_map(static fn(Game $game): int => $game->number, $group->games->toArray());
        $notPlayed = [];

        foreach (GameOrder::pairs($group->entries->count()) as $index => [$home, $away]) {
            $counts =
                true === $group->membership($group->atPosition($home))?->status->counts()
                && true === $group->membership($group->atPosition($away))?->status->counts();

            if ($counts && !in_array($index + 1, $entered, strict: true)) {
                $group->recordGame($index + 1, $home, $away, GameResult::notPlayed());
                $notPlayed[] = $index + 1;
            }
        }

        $import->report->note(sprintf(
            'RLT evening %d: final not played to the end, game %s recorded as not played.',
            $event,
            implode(', ', $notPlayed),
        ));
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

            // 0:0: the game was not played (2019/20 final, Kategorie 2) – recorded so, the group is complete.
            $notPlayed = 0 === $game->homeSets && 0 === $game->awaySets;

            try {
                $group->recordGame($number + 1, $swapped ? $away : $home, $swapped ? $home : $away, match (true) {
                    $notPlayed => GameResult::notPlayed(),
                    $swapped => GameResult::fromSetCount($game->awaySets, $game->homeSets, 3),
                    default => GameResult::fromSetCount($game->homeSets, $game->awaySets, 3),
                });
            } catch (InvalidScore) {
                $import->report->note(sprintf('RLT evening %d: game with invalid set count skipped.', $event));

                continue;
            }

            $import->report->count($notPlayed ? 'RLT games not played' : 'RLT games');
        }
    }
}
