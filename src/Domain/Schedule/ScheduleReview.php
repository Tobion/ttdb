<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\TeamMatchRepository;
use App\Repository\TeamRepository;

/**
 * The TK's view of a group's schedule: matches by round with their conflicts, and the wishes of the
 * round order that are not met – derived from the stored matches, so it stays right after manual edits.
 */
final readonly class ScheduleReview
{
    public function __construct(
        private TeamMatchRepository $matches,
        private TeamRepository $teams,
    ) {}

    /**
     * @return array{
     *     rounds: array<int, list<TeamMatch>>,
     *     conflicts: array<string, list<ScheduleConflict>>,
     *     clubPairsLate: list<list{Team, Team}>,
     *     seedPairsNotLast: list<list{Team, Team}>,
     *     firstHalfRounds: int
     * } rounds by number (0: matches without round, e.g. entered by hand); conflicts by match id
     */
    public function review(MatchGroup $group): array
    {
        $matches = $this->matches->findBy(['group' => $group], ['scheduleRound' => 'ASC', 'scheduledAt' => 'ASC']);
        $rounds = [];

        foreach ($matches as $match) {
            $rounds[$match->scheduleRound ?? 0][] = $match;
        }

        return [
            'rounds' => $rounds,
            'conflicts' => $this->conflicts($group, $matches),
            ...self::wishes($matches),
            'firstHalfRounds' => $this->firstHalfRounds($group, $matches),
        ];
    }

    /**
     * @param list<TeamMatch> $matches
     *
     * @return array<string, list<ScheduleConflict>>
     */
    private function conflicts(MatchGroup $group, array $matches): array
    {
        try {
            $halves = GroupSchedule::halves($group);
        } catch (ScheduleImpossible) {
            $halves = null;
        }

        return ScheduleConflicts::of(
            $matches,
            $halves,
            $this->firstHalfRounds($group, $matches),
            $this->matches->venueOccupancy(),
        );
    }

    /**
     * Same-club pairs not in the first rounds, decisive pairs (seeds 1–2, 3–4, …) not in the last round
     * of the first half.
     *
     * @param list<TeamMatch> $matches
     *
     * @return array{clubPairsLate: list<list{Team, Team}>, seedPairsNotLast: list<list{Team, Team}>}
     */
    private static function wishes(array $matches): array
    {
        $firstHalfRounds = self::generatedFirstHalfRounds($matches);
        $roundOf = [];

        foreach ($matches as $match) {
            if (null === $match->homeTeam || null === $match->awayTeam || null === $match->scheduleRound) {
                continue;
            }

            if ($match->scheduleRound <= $firstHalfRounds) {
                $roundOf[self::pair($match->homeTeam, $match->awayTeam)] = $match->scheduleRound;
            }
        }

        if ([] === $roundOf) {
            return ['clubPairsLate' => [], 'seedPairsNotLast' => []];
        }

        // The teams of the generated schedule – also one that withdrew afterwards (it keeps its seed).
        $teams = [];

        foreach ($matches as $match) {
            foreach ([$match->homeTeam, $match->awayTeam] as $team) {
                if (!(null !== $team && null !== $match->scheduleRound)) {
                    continue;
                }

                $teams[$team->id->toRfc4122()] = $team;
            }
        }

        $teams = array_values($teams);
        usort($teams, static fn(Team $a, Team $b): int => ($a->seed ?? PHP_INT_MAX) <=> ($b->seed ?? PHP_INT_MAX));

        return [
            'clubPairsLate' => self::clubPairsLate($teams, $roundOf),
            'seedPairsNotLast' => self::seedPairsNotLast($teams, $roundOf, $firstHalfRounds),
        ];
    }

    /**
     * Same-club pairs not in the first rounds (2 teams of a club: round 1; 3 teams: rounds 1–3).
     *
     * @param list<Team> $teams by seed
     * @param array<string, int> $roundOf first-half round by pair
     *
     * @return list<list{Team, Team}>
     */
    private static function clubPairsLate(array $teams, array $roundOf): array
    {
        $byClub = [];

        foreach ($teams as $team) {
            $byClub[$team->club->id->toRfc4122()][] = $team;
        }

        $late = [];

        foreach ($byClub as $clubTeams) {
            foreach ($clubTeams as $i => $a) {
                foreach (array_slice($clubTeams, $i + 1) as $b) {
                    if (($roundOf[self::pair($a, $b)] ?? PHP_INT_MAX) <= (count($clubTeams) - 1)) {
                        continue;
                    }

                    $late[] = [$a, $b];
                }
            }
        }

        return $late;
    }

    /**
     * Decisive pairs (seeds 1–2, 3–4, …) not in the last round of the first half.
     *
     * @param list<Team> $teams by seed
     * @param array<string, int> $roundOf first-half round by pair
     *
     * @return list<list{Team, Team}>
     */
    private static function seedPairsNotLast(array $teams, array $roundOf, int $firstHalfRounds): array
    {
        $notLast = [];

        for ($i = 0; ($i + 1) < count($teams); $i += 2) {
            if (($roundOf[self::pair($teams[$i], $teams[$i + 1])] ?? 0) === $firstHalfRounds) {
                continue;
            }

            $notLast[] = [$teams[$i], $teams[$i + 1]];
        }

        return $notLast;
    }

    /**
     * Rounds of the Vorrunde: half of the generated rounds (both halves have the same number, so team
     * changes after generating don't matter); without a generated schedule, from the active teams.
     *
     * @param list<TeamMatch> $matches
     */
    private function firstHalfRounds(MatchGroup $group, array $matches): int
    {
        $generated = self::generatedFirstHalfRounds($matches);

        if ($generated > 0) {
            return $generated;
        }

        $count = count($this->activeTeams($group));

        return 0 === ($count % 2) ? $count - 1 : $count;
    }

    /**
     * @param list<TeamMatch> $matches
     *
     * @return int 0 without generated matches
     */
    private static function generatedFirstHalfRounds(array $matches): int
    {
        $rounds = array_filter(array_map(static fn(TeamMatch $match): ?int => $match->scheduleRound, $matches));

        return [] === $rounds ? 0 : intdiv(max($rounds), num2: 2);
    }

    /**
     * @return list<Team>
     */
    private function activeTeams(MatchGroup $group): array
    {
        return array_values(array_filter(
            $this->teams->findBy(['group' => $group]),
            static fn(Team $team): bool => null === $team->withdrawnAt,
        ));
    }

    private static function pair(Team $a, Team $b): string
    {
        $ids = [$a->id->toRfc4122(), $b->id->toRfc4122()];
        sort($ids);

        return implode('|', $ids);
    }
}
