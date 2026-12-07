<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

/**
 * Pairings of a league group (SPEC §4 item 4): every team plays every other team once per half, one
 * match per team and round (a bye per round for odd team counts). Teams of the same club play each other
 * first; the last round holds the decisive matches of seed neighbours (1–2, 3–4, …, never a same-club
 * pair, which is already in the first round); in between, matches of close seeds tend to come later.
 * Home and away are balanced ({@see HomeAwayBalance}). Pure and deterministic.
 */
final class RoundRobinGenerator
{
    private const string BYE = '';

    /** How many candidate last rounds (best first) are tried before giving up on the seed rule. */
    private const int MAX_LAST_ROUNDS = 25;

    /**
     * @param list<ScheduleTeam> $teams at least two
     */
    public static function generate(array $teams): RoundRobinPlan
    {
        if (count($teams) < 2) {
            throw new \InvalidArgumentException('A round robin needs at least two teams.');
        }

        usort($teams, static fn(ScheduleTeam $a, ScheduleTeam $b): int => [$a->seed, $a->id] <=> [$b->seed, $b->id]);
        $seeds = [];
        $clubs = [];

        foreach ($teams as $index => $team) {
            // Seeds renumbered 1…n in seed order; the bye is the weakest "team".
            $seeds[$team->id] = $index + 1;
            $clubs[$team->id] = $team->club;
        }

        if (1 === (count($teams) % 2)) {
            $seeds[self::BYE] = count($teams) + 1;
        }

        $ids = array_map(strval(...), array_keys($seeds));
        $roundCount = count($ids) - 1;
        $clubRounds = ClubRounds::of($ids, $clubs);
        $rounds = self::rounds($ids, $seeds, $clubRounds, $roundCount);
        $last = array_map(
            static fn(array $pair): string => RoundFactorization::key(...$pair),
            $rounds[$roundCount - 1],
        );
        $unmet = [];

        foreach (array_chunk(array_slice($ids, offset: 0, length: count($teams) - (count($teams) % 2)), length: 2) as [
            $a,
            $b,
        ]) {
            if (in_array(RoundFactorization::key($a, $b), $last, strict: true)) {
                continue;
            }

            $unmet[] = [$seeds[$a], $seeds[$b]];
        }

        $byes = array_map(static function (array $round): ?string {
            foreach ($round as [$a, $b]) {
                if (self::BYE === $a || self::BYE === $b) {
                    return self::BYE === $a ? $b : $a;
                }
            }

            return null;
        }, $rounds);
        $matches = array_map(static fn(array $round): array => array_values(array_filter(
            $round,
            static fn(array $pair): bool => self::BYE !== $pair[0] && self::BYE !== $pair[1],
        )), $rounds);

        return new RoundRobinPlan(HomeAwayBalance::orient($matches), $byes, $unmet);
    }

    /**
     * The best round order: the first candidate last round that completes to a round robin.
     *
     * @param list<string> $ids
     * @param array<string, int> $seeds
     * @param array<string, int> $clubRounds
     *
     * @return list<list<array{string, string}>>
     */
    private static function rounds(array $ids, array $seeds, array $clubRounds, int $roundCount): array
    {
        $candidates = array_slice(
            DecisiveRounds::candidates($ids, $seeds, $clubRounds),
            offset: 0,
            length: self::MAX_LAST_ROUNDS,
        );

        foreach ($candidates as $lastRound) {
            $preset = $clubRounds;

            foreach ($lastRound as $pair) {
                $preset[RoundFactorization::key(...$pair)] = $roundCount - 1;
            }

            $rounds = RoundFactorization::find($ids, $roundCount, $preset);

            if (null !== $rounds) {
                return self::orderRounds($rounds, $clubRounds, $seeds);
            }
        }

        $rounds = RoundFactorization::find($ids, $roundCount, $clubRounds) ?? throw new \LogicException(
            'No round robin found.',
        );

        return self::orderRounds($rounds, $clubRounds, $seeds);
    }

    /**
     * Rounds with same-club pairs first (in their order), the last round last, the others by decreasing
     * seed distance – matches of close seeds tend to come later.
     *
     * @param list<list<array{string, string}>> $rounds
     * @param array<string, int> $clubRounds
     * @param array<string, int> $seeds
     *
     * @return list<list<array{string, string}>>
     */
    private static function orderRounds(array $rounds, array $clubRounds, array $seeds): array
    {
        $last = $rounds[count($rounds) - 1];
        // The club rounds come first – but never past the last round (small groups of one club).
        $clubRoundCount = min([] === $clubRounds ? 0 : max($clubRounds) + 1, count($rounds) - 1);
        $front = array_slice($rounds, offset: 0, length: $clubRoundCount);
        $middle = array_slice($rounds, $clubRoundCount, count($rounds) - $clubRoundCount - 1);
        usort($middle, static fn(array $a, array $b): int => self::distance($b, $seeds) <=> self::distance($a, $seeds));

        return [...$front, ...$middle, $last];
    }

    /**
     * Sum of the squared seed differences of a round's matches (the bye counts as 0).
     *
     * @param list<array{string, string}> $round
     * @param array<string, int> $seeds
     */
    private static function distance(array $round, array $seeds): int
    {
        return array_sum(array_map(static fn(array $pair): int => self::BYE === $pair[0] || self::BYE === $pair[1]
            ? 0
            : ($seeds[$pair[0]] - $seeds[$pair[1]]) ** 2, $round));
    }
}
