<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Competition\CompetitionType;
use App\Domain\Tournament\TournamentRule;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\TournamentRound;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The ranking tournament of a legacy season (PLAN M16): one group per evening (Events type RL) with its
 * participants (Teilnehmer, position = game order) and games. Rounds follow from the dates (see
 * {@see EveningRounds}); all four rounds are created, so the last one
 * stays the final even if the season isn't finished. Categories (decided 2026-12-08): by classification,
 * 1–2 → Kat. 3, 3–4 → Kat. 2, from 5 → Kat. 1; a group gets the category most of its players belong to.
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
        $rounds = $this->rounds($import, $tournament, $evenings, $roundOf);
        $numbers = [];

        foreach ($evenings as $event => $participants) {
            $category = $this->groupCategory($import, $categories, $event, $participants);
            $round = $rounds[$roundOf[$event]];
            $key = $round->number . '|' . $category->name;
            $numbers[$key] = ($numbers[$key] ?? 0) + 1;
            $name = self::ROUNDS === $round->number ? 'Final' : 'Gruppe ' . $numbers[$key];
            $this->groups->import($import, $round, $category, $name, new LegacyEvening($event, $participants));
        }

        $this->entityManager->flush();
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
     * @param array<int, list<int>> $evenings
     * @param array<int, int> $roundOf event number => round number
     *
     * @return array<int, TournamentRound> by number
     */
    private function rounds(SeasonImport $import, Competition $tournament, array $evenings, array $roundOf): array
    {
        $dates = [];

        foreach (array_keys($evenings) as $event) {
            $start = $import->eventStart($event);

            if (null !== $start) {
                $dates[$roundOf[$event]][] = $start->setTime(hour: 0, minute: 0);
            }
        }

        $rounds = [];
        $previous = $import->season->startsOn->modify('+6 weeks');

        for ($number = 1; $number <= self::ROUNDS; ++$number) {
            $from = [] === ($dates[$number] ?? []) ? $previous->modify('+8 weeks') : min($dates[$number]);
            $to = [] === ($dates[$number] ?? []) ? $from->modify('+3 days') : max($dates[$number]);

            if ([] === ($dates[$number] ?? [])) {
                $import->report->note(sprintf('RLT round %d not played yet: week estimated.', $number));
            }

            $rounds[$number] = new TournamentRound(
                $tournament,
                $number,
                self::ROUNDS === $number ? 'Finalrunde' : $number . '. Runde',
                $from,
                $to,
            );
            $this->entityManager->persist($rounds[$number]);
            $previous = $from;
        }

        return $rounds;
    }

    /**
     * The category most of the group's players belong to by their classification.
     *
     * @param array<string, Category> $categories
     * @param list<int> $participants
     */
    private function groupCategory(SeasonImport $import, array $categories, int $event, array $participants): Category
    {
        $votes = array_count_values(array_map(static fn(int $licence): string => self::categoryName(
            $import->classifications[$licence] ?? 0,
        ), $participants));
        arsort($votes);

        if (count($votes) > 1) {
            $import->report->note(sprintf('RLT evening %d: players of several categories, majority taken.', $event));
        }

        return $categories[array_key_first($votes) ?? 'Kategorie 3'];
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
