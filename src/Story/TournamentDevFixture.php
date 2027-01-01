<?php

declare(strict_types=1);

namespace App\Story;

use App\Domain\Competition\CompetitionType;
use App\Domain\Tournament\GameOrder;
use App\Domain\Tournament\GroupResults;
use App\Domain\Tournament\TournamentDraw;
use App\Domain\Tournament\TournamentRegistration;
use App\Entity\Category;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Season;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use App\Repository\TournamentGroupRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ranking tournament of the development data ({@see AppStory}): categories 1 (from 9), 2 (5–8), 3 (1–4),
 * the rounds of the 2026/27 Modus moved to 2027/28, four players per club. Category 2 is played through to
 * the final; categories 1 and 3 have round 1 published with one group played, category 1 also a draft of
 * round 2.
 */
final readonly class TournamentDevFixture
{
    public function __construct(
        private TournamentRegistration $registration,
        private TournamentDraw $draw,
        private TournamentGroupRepository $groups,
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * @param array<int, Club> $clubs
     */
    public function create(Season $season, array $clubs): void
    {
        $tournament = new Competition($season, CompetitionType::Tournament, 'Ranglistenturnier', 'RLT');
        $this->entityManager->persist($tournament);
        $categories = [];

        foreach ([1 => [9, null], 2 => [5, 8], 3 => [1, 4]] as $number => [$min, $max]) {
            $category = new Category($tournament, 'Kategorie ' . $number, $number);
            $category->changeClassificationRange($min, $max);
            $this->entityManager->persist($category);
            $tournament->categories->add($category);
            $categories[$number] = $category;
        }

        $rounds = [];

        foreach ([
            ['1. Runde',   '2027-09-20'],
            ['2. Runde',   '2027-11-15'],
            ['3. Runde',   '2028-01-24'],
            ['Finalrunde', '2028-03-06'],
        ] as $index => [$name, $monday]) {
            $from = new \DateTimeImmutable($monday);
            $rounds[$index + 1] = new TournamentRound($tournament, $index + 1, $name, $from, $from->modify('+3 days'));
            $this->entityManager->persist($rounds[$index + 1]);
        }

        $this->entityManager->flush();

        foreach ($clubs as $club) {
            $this->registration->register(
                $tournament,
                $club,
                array_slice($this->registration->candidates($tournament, $club), offset: 0, length: 4),
                null,
            );
        }

        $this->entityManager->flush();

        foreach ($categories as $category) {
            $this->draw->propose($rounds[1], $category);
            $this->date($rounds[1], $category);
            $this->draw->publish($rounds[1], $category);
        }

        $this->entityManager->flush();

        // Categories 1 and 3: only the first group of round 1 is played.
        foreach ([$categories[1], $categories[3]] as $category) {
            $this->play($this->groups->findByRoundAndCategory($rounds[1], $category)[0], $rounds[1], $clubs);
        }

        // Category 2: played through to the final.
        $this->playRound($rounds[1], $categories[2], $clubs);

        foreach ([$rounds[2], $rounds[3], $rounds[4]] as $round) {
            $this->draw->propose($round, $categories[2]);
            $this->date($round, $categories[2]);
            $this->draw->publish($round, $categories[2]);
            $this->entityManager->flush();
            $this->playRound($round, $categories[2], $clubs);
        }

        $this->draw->propose($rounds[2], $categories[1]);
    }

    /**
     * Every group needs a date before it is published: the round's Tuesday (venue and leader follow when
     * it is played).
     */
    private function date(TournamentRound $round, Category $category): void
    {
        foreach ($this->groups->findByRoundAndCategory($round, $category) as $group) {
            $this->draw->schedule($group, $round->weekFrom->modify('+1 day')->setTime(19, 30), null, null);
        }
    }

    /**
     * @param array<int, Club> $clubs
     */
    private function playRound(TournamentRound $round, Category $category, array $clubs): void
    {
        foreach ($this->groups->findByRoundAndCategory($round, $category) as $group) {
            $this->play($group, $round, $clubs);
        }

        $this->entityManager->flush();
    }

    /**
     * All games with random results, on the round's Tuesday at a club's venue, the first player as group
     * leader.
     *
     * @param array<int, Club> $clubs
     */
    private function play(TournamentGroup $group, TournamentRound $round, array $clubs): void
    {
        $results = [];

        foreach (array_keys(GameOrder::pairs($group->entries->count())) as $index) {
            $results[$index + 1] = RandomMatchReports::randomGame();
        }

        GroupResults::record($group, $results, []);
        $host = $clubs[ord($group->name[-1]) % count($clubs)]->venues->first();
        $group->schedule(
            $round->weekFrom->modify('+1 day')->setTime(19, 30),
            false === $host ? null : $host,
            $group->atPosition(1),
        );
        $this->entityManager->flush();
    }
}
