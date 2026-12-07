<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Domain\Player\CurrentClassification;
use App\Entity\MatchGroup;
use App\Entity\Player;
use App\Entity\Team;
use App\Repository\TeamRepository;

/**
 * Seeds of a league group (SPEC §4 item 4): by the sum of the regular players' classifications in effect
 * now (strongest = 1, ties by team number, then name); the TK may change them before generating.
 */
final readonly class GroupSeeding
{
    public function __construct(
        private TeamRepository $teams,
        private CurrentClassification $classifications,
    ) {}

    /**
     * The group's active (not withdrawn) teams with their classification sum now, by seed (unseeded last).
     *
     * @return list<array{team: Team, points: int}>
     */
    public function list(MatchGroup $group): array
    {
        $season = $group->category->competition->season;
        $list = array_map(fn(Team $team): array => [
            'team' => $team,
            'points' => array_sum(array_map(
                fn(Player $player): int => $this->classifications->of($player, $season)->value ?? 0,
                $team->players(),
            )),
        ], $this->teamsOf($group));
        usort(
            $list,
            static fn(array $a, array $b): int => (
                [$a['team']->seed ?? PHP_INT_MAX, $a['team']->number, $a['team']->name] <=> [
                    $b['team']->seed ?? PHP_INT_MAX,
                    $b['team']->number,
                    $b['team']->name,
                ]
            ),
        );

        return $list;
    }

    /**
     * Seeds 1, 2, … by the classification sum now; the sum is kept with the team.
     */
    public function seedByPoints(MatchGroup $group): void
    {
        $list = $this->list($group);
        usort(
            $list,
            static fn(array $a, array $b): int => (
                [$b['points'], $a['team']->number, $a['team']->name] <=> [
                    $a['points'],
                    $b['team']->number,
                    $b['team']->name,
                ]
            ),
        );

        foreach ($list as $index => $entry) {
            $entry['team']->changeSeed($index + 1, $entry['points']);
        }
    }

    /**
     * Seeds set by the TK, then renumbered 1…n without gaps (unseeded teams last).
     *
     * @param array<string, ?int> $seeds by team id (RFC 4122)
     */
    public function changeSeeds(MatchGroup $group, array $seeds): void
    {
        $teams = $this->teamsOf($group);

        foreach ($teams as $team) {
            $id = $team->id->toRfc4122();

            if (array_key_exists($id, $seeds)) {
                $team->changeSeed($seeds[$id], $team->seedPoints);
            }
        }

        $this->renumber($group);
    }

    /**
     * Renumbers the seeds 1…n (unseeded teams last, by number) and keeps the current classification sums.
     *
     * @return list<Team> by seed
     */
    public function renumber(MatchGroup $group): array
    {
        $teams = [];

        foreach ($this->list($group) as $index => $entry) {
            $entry['team']->changeSeed($index + 1, $entry['points']);
            $teams[] = $entry['team'];
        }

        return $teams;
    }

    /**
     * @return list<Team>
     */
    private function teamsOf(MatchGroup $group): array
    {
        return array_values(array_filter(
            $this->teams->findBy(['group' => $group]),
            static fn(Team $team): bool => null === $team->withdrawnAt,
        ));
    }
}
