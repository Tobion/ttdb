<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Competition\CompetitionType;
use App\Domain\Tournament\CategoryAssignment;
use App\Domain\Tournament\TournamentRule;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\TournamentRound;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The ranking tournament of a legacy season (PLAN M16): one group per evening (Events type RL) with its
 * participants (Teilnehmer, position = game order) and games. Rounds follow from the dates (see
 * {@see EveningRounds}); all four rounds are created, so the last one stays the final even if the season isn't
 * finished – except for the seasons until 2017/18, whose third round was the final. Categories: the groups of players who met (see
 * {@see LegacyTournamentCategories}); classification ranges: a running season today's (decided 2026-12-08:
 * 1–2 → Kat. 3, 3–4 → Kat. 2, from 5 → Kat. 1), a finished one its own, from its players (see ranges()).
 */
final readonly class TournamentImport
{
    private const int ROUNDS = 4;

    /** Category name => [min, max] classification. */
    private const array CATEGORIES = ['Kategorie 1' => [5, null], 'Kategorie 2' => [3, 4], 'Kategorie 3' => [1, 2]];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentGroupImport $groups,
        private ClockInterface $clock,
    ) {}

    public function import(SeasonImport $import): void
    {
        $evenings = $this->evenings($import);

        if ([] === $evenings) {
            return;
        }

        $tournament = new Competition($import->season, CompetitionType::Tournament, 'Ranglistenturnier', 'RLT');
        $tournament->changeTournamentSettings(TournamentRule::SffsRanking, null);
        $this->entityManager->persist($tournament);
        $roundOf = $this->roundOfEvenings($import, $evenings);
        $roundCount = self::roundCount($import, $roundOf);
        $rounds = $this->rounds($import, $tournament, $evenings, $roundOf, $roundCount);
        $finals = array_keys(array_filter($roundOf, static fn(int $round): bool => $roundCount === $round));
        [$categoryOf, $groups] = LegacyTournamentCategories::of(
            $evenings,
            $finals,
            $import->classifications,
            array_keys(self::CATEGORIES),
            self::categoryName(...),
        );

        if ($groups > count(self::CATEGORIES)) {
            $import->report->note(sprintf(
                'RLT: %d groups of players who met, categories by the classification of most of their players.',
                $groups,
            ));
        }

        // Only the categories that were played (2016/17 had two).
        $categories = [];
        $sort = 0;

        foreach (self::CATEGORIES as $name => [$min, $max]) {
            ++$sort;

            if (in_array($name, $categoryOf, strict: true)) {
                $categories[$name] = new Category($tournament, $name, $sort);
                $categories[$name]->changeClassificationRange($min, $max);
                $this->entityManager->persist($categories[$name]);
            }
        }

        $import->tournamentCategoryOf = self::playerCategories($evenings, $categoryOf);
        $numbers = [];
        $finals = array_count_values(array_map(
            static fn(int $event): string => $categoryOf[$event],
            array_keys(array_filter($roundOf, static fn(int $round): bool => $roundCount === $round)),
        ));

        foreach ($evenings as $event => $participants) {
            $category = $categories[$categoryOf[$event]];
            $round = $rounds[$roundOf[$event]];
            $key = $round->number . '|' . $category->name;
            $numbers[$key] = ($numbers[$key] ?? 0) + 1;
            $name = match (true) {
                $roundCount !== $round->number => 'Gruppe ' . $numbers[$key],
                1 === ($finals[$category->name] ?? 1) => 'Final',
                default => 'Final ' . $numbers[$key],
            };
            $group = $this->groups->import($import, $round, $category, $name, new LegacyEvening($event, $participants));

            if ($roundCount === $round->number) {
                TournamentGroupImport::cutShort($import, $group, $event);
            }

            TournamentGroupImport::noteMissingGames($import, $group, $event);
        }

        $this->ranges($import, $categories);
        $this->entityManager->flush();
    }

    /**
     * The classification ranges: a running season keeps today's (decided 2026-12-08, used for the players
     * entered from now on). A finished one gets its own, from its players – the lines moved over the years:
     * the weakest category from 1 to its highest classified player, each stronger one from there + 1 to its
     * highest, the strongest open-ended (2008/09: 1–2, 3–5, from 6). Players outside their category's range
     * count as placed by hand. No ranges if a category's highest isn't above the one below it.
     *
     * @param array<string, Category> $categories strongest first
     */
    private function ranges(SeasonImport $import, array $categories): void
    {
        $today = $this->clock->now()->setTime(hour: 0, minute: 0);

        if ($today <= $import->season->endsOn) {
            return;
        }

        $highest = [];

        foreach ($import->tournamentEntries as $licence => $entry) {
            $name = $entry?->category?->name;

            if (null !== $name) {
                $highest[$name] = max($highest[$name] ?? 0, $import->classifications[$licence] ?? 0);
            }
        }

        $ranges = self::rangesUpTo($highest, array_keys($categories));

        foreach ($categories as $name => $category) {
            [$min, $max] = $ranges[$name] ?? [null, null];
            $category->changeClassificationRange($min, $max);
        }

        if ([] === $ranges) {
            $import->report->note('RLT: no classification ranges (the categories\' players overlap).');
        }

        foreach ($import->tournamentEntries as $licence => $entry) {
            if (null === $entry?->category) {
                continue;
            }

            $entry->assignCategory(
                $entry->category,
                $entry->category->coversClassification($import->classifications[$licence] ?? 0)
                    ? CategoryAssignment::Automatic
                    : CategoryAssignment::Manual,
            );
        }
    }

    /**
     * @param array<string, int> $highest highest classification by category name (categories with players)
     * @param list<string> $names all category names, strongest first
     *
     * @return array<string, array{int, ?int}> [min, max] by category name; empty if they can't be told apart
     */
    private static function rangesUpTo(array $highest, array $names): array
    {
        $used = array_values(array_filter(array_reverse($names), static fn(string $name): bool => array_key_exists(
            $name,
            $highest,
        )));
        $ranges = [];
        $from = 1;

        foreach ($used as $index => $name) {
            $to = (count($used) - 1) === $index ? null : $highest[$name];

            if (null !== $to && $to < $from) {
                return [];
            }

            $ranges[$name] = [$from, $to];
            $from = ($to ?? 0) + 1;
        }

        return $ranges;
    }

    /**
     * Participants (licence numbers in position order) by RL event.
     *
     * @return array<int, list<int>>
     */
    private function evenings(SeasonImport $import): array
    {
        $evenings = [];

        foreach ($import->source->rows(LegacyTable::Participants) as $row) {
            $event = $import->event($row->int('TlnEvNr'));

            if ('RL' === $event?->string('EvType')) {
                $evenings[$row->int('TlnEvNr')][$row->int('TlnPos')] = $row->int('TlnLizNr');
            }
        }

        ksort($evenings);

        return array_map(static function (array $positions): array {
            ksort($positions);

            return array_values($positions);
        }, $evenings);
    }

    /**
     * @param array<int, list<int>> $evenings
     *
     * @return array<int, int> event number => round number
     */
    private function roundOfEvenings(SeasonImport $import, array $evenings): array
    {
        $dates = [];

        foreach (array_keys($evenings) as $event) {
            $dates[$event] = $import->eventStart($event);
        }

        $periods = new EveningRounds($dates, self::ROUNDS);

        if ($periods->periods > self::ROUNDS) {
            $import->report->note(sprintf(
                'RLT: evenings spread over %d periods, the later ones put into the final.',
                $periods->periods,
            ));
        }

        return $periods->roundOf;
    }

    /**
     * Each player's category: the one most of their evenings had (a player who changed category, like 2008/09
     * licence 2987 after round 1, is entered where they played most – the latest on a tie).
     *
     * @param array<int, list<int>> $evenings
     * @param array<int, string> $categoryOf category name by event number
     *
     * @return array<int, string> by licence number
     */
    private static function playerCategories(array $evenings, array $categoryOf): array
    {
        $counts = [];

        foreach ($evenings as $event => $participants) {
            foreach ($participants as $licence) {
                $counts[$licence][$categoryOf[$event]] = ($counts[$licence][$categoryOf[$event]] ?? 0) + 1;
            }
        }

        return array_map(static function (array $byCategory): string {
            $most = max($byCategory);

            return (string) array_key_last(array_filter($byCategory, static fn(int $count): bool => $most === $count));
        }, $counts);
    }

    /**
     * Four rounds, the last one the final – but until 2017/18 the third round was the final: the last round
     * played has no more groups than there are categories (one final each). A season cut short or still
     * running (several groups per category) keeps the four rounds.
     *
     * @param array<int, int> $roundOf event number => round number
     */
    private static function roundCount(SeasonImport $import, array $roundOf): int
    {
        $last = max($roundOf);
        $groups = count(array_keys($roundOf, $last, strict: true));

        if ($last >= self::ROUNDS || $last < 2 || $groups > count(self::CATEGORIES)) {
            return self::ROUNDS;
        }

        $import->report->note(sprintf('RLT: %d rounds, the last one the final (evenings: %d).', $last, $groups));

        return $last;
    }

    /**
     * @param array<int, list<int>> $evenings
     * @param array<int, int> $roundOf event number => round number
     *
     * @return array<int, TournamentRound> by number
     */
    private function rounds(
        SeasonImport $import,
        Competition $tournament,
        array $evenings,
        array $roundOf,
        int $roundCount,
    ): array {
        $dates = [];

        foreach (array_keys($evenings) as $event) {
            $start = $import->eventStart($event);

            if (null !== $start) {
                $dates[$roundOf[$event]][] = $start->setTime(hour: 0, minute: 0);
            }
        }

        $rounds = [];
        $previous = $import->season->startsOn->modify('+6 weeks');

        for ($number = 1; $number <= $roundCount; ++$number) {
            $from = [] === ($dates[$number] ?? []) ? $previous->modify('+8 weeks') : min($dates[$number]);
            $to = [] === ($dates[$number] ?? []) ? $from->modify('+3 days') : max($dates[$number]);

            if ([] === ($dates[$number] ?? [])) {
                $import->report->note(sprintf('RLT round %d not played yet: week estimated.', $number));
            }

            $rounds[$number] = new TournamentRound(
                $tournament,
                $number,
                $roundCount === $number ? 'Finalrunde' : $number . '. Runde',
                $from,
                $to,
            );
            $this->entityManager->persist($rounds[$number]);
            $previous = $from;
        }

        return $rounds;
    }

    public static function categoryName(int $classification): string
    {
        foreach (self::CATEGORIES as $name => [$min, $max]) {
            if ($classification >= $min && (null === $max || $classification <= $max)) {
                return $name;
            }
        }

        return 'Kategorie 3';
    }
}
