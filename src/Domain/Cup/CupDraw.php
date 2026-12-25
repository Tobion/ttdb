<?php

declare(strict_types=1);

namespace App\Domain\Cup;

use App\Domain\Player\CurrentClassification;
use App\Entity\Category;
use App\Entity\Player;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\TeamMatchRepository;
use App\Repository\TeamRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The TK's cup draw per category (SPEC §2.4): seeding by classification sum, the bracket as a draft
 * built from the seeds (the TK adjusts it by changing seeds and rebuilding, or by swapping home/away),
 * then publishing it.
 */
final readonly class CupDraw
{
    public function __construct(
        private TeamRepository $teams,
        private TeamMatchRepository $matches,
        private CurrentClassification $classifications,
        private CupAdvancement $advancement,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * Teams of the category with the sum of their players' classifications in effect now, strongest
     * first (ties by name).
     *
     * @return list<array{team: Team, points: int}>
     */
    public function seedingList(Category $category): array
    {
        $season = $category->competition->season;
        $list = array_map(fn(Team $team): array => [
            'team' => $team,
            'points' => array_sum(array_map(
                fn(Player $player): int => $this->classifications->of($player, $season)->value ?? 0,
                $team->players(),
            )),
        ], $this->teamsOf($category));
        usort(
            $list,
            static fn(array $a, array $b): int => [$b['points'], $a['team']->name] <=> [$a['points'], $b['team']->name],
        );

        return $list;
    }

    /**
     * Seeds 1, 2, … by the classification sum now; the sum is kept as the team's seed points.
     */
    public function seedByPoints(Category $category): void
    {
        $this->assertDraft($category);

        foreach ($this->seedingList($category) as $index => $entry) {
            $entry['team']->changeSeed($index + 1, $entry['points']);
        }
    }

    /**
     * Seeds set by the TK (null: unseeded, placed after the seeded teams).
     *
     * @param array<string, ?int> $seeds by team id (RFC 4122)
     */
    public function changeSeeds(Category $category, array $seeds): void
    {
        $this->assertDraft($category);

        foreach ($this->teamsOf($category) as $team) {
            $id = $team->id->toRfc4122();

            if (array_key_exists($id, $seeds)) {
                $team->changeSeed($seeds[$id], $team->seedPoints);
            }
        }
    }

    /**
     * (Re)builds the draft bracket from the seeds: all rounds at once, byes to the top seeds, the weaker
     * seed at home. The classification sums in effect now are kept with the teams. Flushes.
     *
     * @throws CupDrawImpossible
     */
    public function build(Category $category): void
    {
        $this->assertDraft($category);
        $teams = $this->seeded($category);

        if (count($teams) < 2) {
            throw new CupDrawImpossible('too_few_teams', 'A bracket needs at least two teams.');
        }

        // Withdrawn teams take no part: their seeds would collide with the renumbered ones.
        foreach ($this->teams->findBy(['category' => $category]) as $team) {
            if (null === $team->withdrawnAt) {
                continue;
            }

            $team->changeSeed(null);
        }

        foreach ($this->matches->findBy(['category' => $category]) as $match) {
            $this->entityManager->remove($match);
        }

        $this->entityManager->flush();
        $competition = $category->competition;
        $firstRound = BracketBuilder::firstRound(count($teams));

        foreach ($firstRound as $slot => [$upper, $lower]) {
            if (null === $lower) {
                continue;
            }

            $match = new TeamMatch($competition, $teams[$lower - 1], $teams[$upper - 1]);
            $match->placeInBracket($category, 1, $slot);
            $this->entityManager->persist($match);
        }

        for (
            $round = 2, $slots = intdiv(count($firstRound), num2: 2);
            $slots >= 1;
            ++$round, $slots = intdiv($slots, num2: 2)
        ) {
            for ($slot = 0; $slot < $slots; ++$slot) {
                $match = new TeamMatch($competition, null, null);
                $match->placeInBracket($category, $round, $slot);
                $this->entityManager->persist($match);
            }
        }

        $category->limitRoundDeadlines(BracketBuilder::rounds(count($teams)));
        $this->entityManager->flush();

        foreach ($firstRound as $slot => [$upper, $lower]) {
            if (null !== $lower) {
                continue;
            }

            $this->advancement->place($category, 1, $slot, $teams[$upper - 1], []);
        }

        $this->entityManager->flush();
    }

    public function swapHomeAway(TeamMatch $match): void
    {
        $match->pairCupTeams($match->awayTeam, $match->homeTeam);
    }

    public function publish(Category $category): void
    {
        if ([] === $this->matches->findBy(['category' => $category])) {
            throw new CupDrawImpossible('nothing_to_publish', 'There is no bracket to publish.');
        }

        $category->publishBracket($this->clock->now());
    }

    /**
     * Teams by seed (unseeded last, by name), renumbered 1, 2, … without gaps, with their seed points.
     *
     * @return list<Team>
     */
    private function seeded(Category $category): array
    {
        $teams = $this->teamsOf($category);
        usort(
            $teams,
            static fn(Team $a, Team $b): int => (
                [$a->seed ?? PHP_INT_MAX, $a->name] <=> [$b->seed ?? PHP_INT_MAX, $b->name]
            ),
        );

        $points = [];

        foreach ($this->seedingList($category) as $entry) {
            $points[$entry['team']->id->toRfc4122()] = $entry['points'];
        }

        foreach ($teams as $index => $team) {
            $team->changeSeed($index + 1, $points[$team->id->toRfc4122()] ?? null);
        }

        return $teams;
    }

    /**
     * @return list<Team> active (not withdrawn) teams of the category
     */
    private function teamsOf(Category $category): array
    {
        return array_values(array_filter(
            $this->teams->findBy(['category' => $category]),
            static fn(Team $team): bool => null === $team->withdrawnAt,
        ));
    }

    private function assertDraft(Category $category): void
    {
        if ($category->isBracketPublished()) {
            throw new CupDrawImpossible('published', 'The bracket is published.');
        }
    }
}
