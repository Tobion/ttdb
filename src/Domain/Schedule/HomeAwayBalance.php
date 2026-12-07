<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

/**
 * Home and away of a half (SPEC §4 item 4): round by round, the team with fewer home matches so far plays
 * at home – on a tie the one that played away in the previous round (few home/away streaks). Where that
 * leaves a team with one home match too many or too few, a chain of matches is flipped.
 */
final class HomeAwayBalance
{
    /**
     * @param list<list<array{string, string}>> $rounds pairs per round (unordered)
     *
     * @return list<list<array{string, string}>> [home, away] per match
     */
    public static function orient(array $rounds): array
    {
        $homes = [];
        $lastWasHome = [];
        $oriented = [];

        foreach ($rounds as $round) {
            $matches = [];

            foreach ($round as [$a, $b]) {
                $preference = static fn(string $id): array => [$homes[$id] ?? 0, $lastWasHome[$id] ?? false];
                [$home, $away] = $preference($a) <= $preference($b) ? [$a, $b] : [$b, $a];
                $homes[$home] = ($homes[$home] ?? 0) + 1;
                $lastWasHome[$home] = true;
                $lastWasHome[$away] = false;
                $matches[] = [$home, $away];
            }

            $oriented[] = $matches;
        }

        return self::balance($oriented);
    }

    /**
     * Each team ⌊g/2⌋ or ⌈g/2⌉ home matches of its g matches: flips a chain u→…→v ("x→y": x at home
     * against y), which moves one home match from u to v and leaves the teams in between unchanged.
     *
     * @param list<list<array{string, string}>> $rounds
     *
     * @return list<list<array{string, string}>>
     */
    private static function balance(array $rounds): array
    {
        $teams = array_values(array_unique(array_merge(...array_merge(...$rounds))));
        $games = count($teams) - 1;
        $min = intdiv($games, num2: 2);
        $max = intdiv($games + 1, num2: 2);

        for ($guard = 0; $guard < (count($teams) ** 2); ++$guard) {
            $path = self::nextFlip($rounds, self::homes($rounds, $teams), $min, $max);

            if (null === $path) {
                break;
            }

            foreach ($path as [$round, $index]) {
                $rounds[$round][$index] = [$rounds[$round][$index][1], $rounds[$round][$index][0]];
            }
        }

        return $rounds;
    }

    /**
     * The chain to flip next: from a team with too many home matches (or towards one with too few).
     *
     * @param list<list<array{string, string}>> $rounds
     * @param array<string, int> $homes
     *
     * @return list<array{int, int}>|null null when balanced (or nothing helps)
     */
    private static function nextFlip(array $rounds, array $homes, int $min, int $max): ?array
    {
        $over = array_keys(array_filter($homes, static fn(int $count): bool => $count > $max));
        $under = array_keys(array_filter($homes, static fn(int $count): bool => $count < $min));

        if ([] !== $over) {
            return self::homePath($rounds, [$over[0]], static fn(string $id): bool => $homes[$id] < $max);
        }

        if ([] === $under) {
            return null;
        }

        $sources = array_map(
            strval(...),
            array_keys(array_filter($homes, static fn(int $count): bool => $count > $min)),
        );

        return self::homePath($rounds, $sources, static fn(string $id): bool => $id === $under[0]);
    }

    /**
     * @param list<list<array{string, string}>> $rounds
     * @param list<string> $teams
     *
     * @return array<string, int>
     */
    private static function homes(array $rounds, array $teams): array
    {
        $homes = array_fill_keys($teams, value: 0);

        foreach (array_merge(...$rounds) as [$home]) {
            ++$homes[$home];
        }

        return $homes;
    }

    /**
     * Breadth-first search for a chain of matches s→…→t (each step: at home against the next team).
     *
     * @param list<list<array{string, string}>> $rounds
     * @param list<string> $sources
     * @param \Closure(string): bool $isTarget
     *
     * @return list<array{int, int}>|null [round, match index] of the chain
     */
    private static function homePath(array $rounds, array $sources, \Closure $isTarget): ?array
    {
        $edges = [];

        foreach ($rounds as $round => $matches) {
            foreach ($matches as $index => [$home, $away]) {
                $edges[$home][] = [$away, $round, $index];
            }
        }

        $previous = [];
        $queue = $sources;
        $seen = array_fill_keys($sources, value: true);

        while ([] !== $queue) {
            $team = array_shift($queue);

            foreach ($edges[$team] ?? [] as [$next, $round, $index]) {
                if (array_key_exists($next, $seen)) {
                    continue;
                }

                $seen[$next] = true;
                $previous[$next] = [$team, $round, $index];

                if ($isTarget($next)) {
                    return self::chain($previous, $next);
                }

                $queue[] = $next;
            }
        }

        return null;
    }

    /**
     * @param array<string, array{string, int, int}> $previous
     *
     * @return list<array{int, int}>
     */
    private static function chain(array $previous, string $end): array
    {
        $path = [];

        for ($at = $end; array_key_exists($at, $previous); $at = $previous[$at][0]) {
            $path[] = [$previous[$at][1], $previous[$at][2]];
        }

        return $path;
    }
}
