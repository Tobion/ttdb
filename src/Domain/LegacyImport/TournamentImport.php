<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Competition\CompetitionType;
use App\Domain\Tournament\TournamentRule;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\TournamentEntry;
use App\Entity\TournamentRound;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The ranking tournament of a legacy season (PLAN M16): one group per evening (Events type RL) with its
 * participants (Teilnehmer, position = game order) and games. Rounds follow from the dates (see
 * {@see EveningRounds}); all four rounds are created, so the last one stays the final even if the season isn't
 * finished – except for the seasons until 2017/18, whose third round was the final. Categories: the groups of players who met (see
 * {@see LegacyTournamentCategories}); their classification ranges (decided 2026-12-08) are today's:
 * 1–2 → Kat. 3, 3–4 → Kat. 2, from 5 → Kat. 1 – older seasons drew the lines elsewhere.
 */
final readonly class TournamentImport
{
    private const int ROUNDS = 4;

    /** Category name => [min, max] classification. */
    private const array CATEGORIES = ['Kategorie 1' => [5, null], 'Kategorie 2' => [3, 4], 'Kategorie 3' => [1, 2]];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private TournamentGroupImport $groups,
    ) {}

    public function import(SeasonImport $import): void
    {
        $evenings = $this->evenings($import);

        if ([] === $evenings) {
            return;
        }

        $tournament = new Competition($import->season, CompetitionType::Tournament, 'Ranglistenturnier');
        $tournament->changeTournamentSettings(TournamentRule::SffsRanking, null);
        $this->entityManager->persist($tournament);
        $categories = [];

        foreach (self::CATEGORIES as $name => [$min, $max]) {
            $categories[$name] = new Category($tournament, $name, count($categories) + 1);
            $categories[$name]->changeClassificationRange($min, $max);
            $this->entityManager->persist($categories[$name]);
        }

        $roundOf = $this->roundOfEvenings($import, $evenings);
        $roundCount = self::roundCount($import, $roundOf);
        $rounds = $this->rounds($import, $tournament, $evenings, $roundOf, $roundCount);
        [$categoryOf, $groups] = LegacyTournamentCategories::of(
            $evenings,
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

        self::rangesIfTheyFit($import, $categories);
        $this->entityManager->flush();
    }

    /**
     * Today's classification ranges describe the categories since 2018/19 (a few players placed by hand);
     * before, the lines were drawn elsewhere (a quarter of the players or more outside them) – no range then,
     * rather than a wrong one.
     *
     * @param array<string, Category> $categories
     */
    private static function rangesIfTheyFit(SeasonImport $import, array $categories): void
    {
        $entries = array_filter($import->tournamentEntries);
        // By the licence number of the legacy data: the player's own may have been released since.
        $outside = array_filter(
            $entries,
            static fn(TournamentEntry $entry, int $licence): bool => (
                self::categoryName($import->classifications[$licence] ?? 0) !== $entry->category?->name
            ),
            ARRAY_FILTER_USE_BOTH,
        );

        if ((count($outside) * 10) <= count($entries)) {
            return;
        }

        foreach ($categories as $category) {
            $category->changeClassificationRange(null, null);
        }

        $import->report->note(sprintf(
            'RLT: %d of %d players outside today\'s classification ranges – the categories get none.',
            count($outside),
            count($entries),
        ));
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
