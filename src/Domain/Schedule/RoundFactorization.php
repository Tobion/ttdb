<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

/**
 * Splits all pairs of an even number of teams into rounds (perfect matchings), respecting the preset
 * round of some pairs – a small backtracking search (groups have about 4–10 teams).
 */
final class RoundFactorization
{
    /** Upper bound of the search per attempt. */
    private const int MAX_STEPS = 200_000;

    /** @var list<list<array{string, string}>> */
    private array $rounds;

    /** @var list<array<string, true>> teams already playing, per round */
    private array $busy;

    /** @var array<string, true> pairs already placed */
    private array $placed = [];

    private int $steps = 0;

    /**
     * @param list<string> $ids
     * @param array<string, int> $preset pair key ("a|b") => round index
     */
    private function __construct(
        private readonly array $ids,
        private readonly int $roundCount,
        array $preset,
    ) {
        $this->rounds = array_fill(0, max(0, $roundCount), []);
        $this->busy = array_fill(0, max(0, $roundCount), []);

        foreach ($preset as $key => $round) {
            [$a, $b] = explode('|', $key);
            $this->add($round, $a, $b);
        }
    }

    /**
     * @param list<string> $ids
     * @param array<string, int> $preset pair key ("a|b") => round index
     *
     * @return list<list<array{string, string}>>|null null if the search gives up
     */
    public static function find(array $ids, int $roundCount, array $preset): ?array
    {
        $search = new self($ids, $roundCount, $preset);

        return $search->fill(0) ? $search->rounds : null;
    }

    public static function key(string $a, string $b): string
    {
        return $a < $b ? $a . '|' . $b : $b . '|' . $a;
    }

    private function fill(int $round): bool
    {
        if ($round === $this->roundCount) {
            return true;
        }

        $open = array_values(array_filter(
            $this->ids,
            fn(string $id): bool => !array_key_exists($id, $this->busy[$round]),
        ));

        if ([] === $open) {
            return $this->fill($round + 1);
        }

        ++$this->steps;

        if ($this->steps > self::MAX_STEPS) {
            return false;
        }

        $first = array_shift($open);

        foreach ($open as $partner) {
            if (array_key_exists(self::key($first, $partner), $this->placed)) {
                continue;
            }

            $this->add($round, $first, $partner);

            if ($this->fill($round)) {
                return true;
            }

            $this->remove($round, $first, $partner);
        }

        return false;
    }

    private function add(int $round, string $a, string $b): void
    {
        $this->rounds[$round][] = [$a, $b];
        $this->busy[$round][$a] = true;
        $this->busy[$round][$b] = true;
        $this->placed[self::key($a, $b)] = true;
    }

    private function remove(int $round, string $a, string $b): void
    {
        array_pop($this->rounds[$round]);
        unset($this->busy[$round][$a], $this->busy[$round][$b], $this->placed[self::key($a, $b)]);
    }
}
