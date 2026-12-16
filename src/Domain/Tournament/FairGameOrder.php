<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * The order of the games of a drawn group (SPEC §2.3), everyone against everyone:
 *
 * 1. the games between players of the same club,
 * 2. the other games, those between players far apart in strength first,
 * 3. the games between neighbours in strength: …, 5–6, 3–4 and at the very end 1–2.
 *
 * Within this, as few players as possible play twice in a row and the games are spread evenly over the players.
 * The same clubs always give the same order.
 */
final class FairGameOrder
{
    private const int SAME_CLUB = 0;
    private const int OTHERS = 1;
    private const int NEIGHBOURS = 2;

    /** Limit of the search, reached only by groups of 7 and more (the draw makes groups of at most 6). */
    private const int MAX_STEPS = 3000;

    private int $steps = 0;

    /** @var array<string, true> states (open games, last game, repeats left) known to lead nowhere */
    private array $deadEnds = [];

    /**
     * @param list<?string> $clubs
     */
    private function __construct(
        private readonly array $clubs,
    ) {}

    /**
     * @param list<?string> $clubs club of the player at each position, strongest first (null: no club)
     *
     * @return list<array{int, int}> pairs of positions (1…n), the stronger player first
     */
    public static function pairs(array $clubs): array
    {
        $order = new self($clubs);
        $open = $order->allPairs();

        // As few repeats as possible: first those nobody can avoid, then one more each time.
        for ($repeats = $order->unavoidableRepeats($open); $order->steps < self::MAX_STEPS; ++$repeats) {
            $games = $order->complete([], $open, $repeats);

            if (null !== $games) {
                return $games;
            }
        }

        return $order->withoutSearch($open);
    }

    /**
     * The next game is always one with the fewest players of the last game: good, not always the best.
     *
     * @param list<array{int, int}> $open
     *
     * @return list<array{int, int}>
     */
    private function withoutSearch(array $open): array
    {
        $played = [];
        $last = [];

        while ([] !== $open) {
            $candidates = $this->candidates($played, $open);
            usort(
                $candidates,
                static fn(array $a, array $b): int => (
                    count(array_intersect($a, $last)) <=> count(array_intersect($b, $last))
                ),
            );
            $last = $candidates[0];
            $played[] = $last;
            $open = self::without($open, $last);
        }

        return $played;
    }

    /**
     * How often players must play twice in a row at least: in a block of n games, a player with more than every
     * other game of it.
     *
     * @param list<array{int, int}> $open
     */
    private function unavoidableRepeats(array $open): int
    {
        $blocks = [];

        foreach ($open as $pair) {
            $blocks[$this->block($pair)][] = $pair;
        }

        $repeats = 0;

        foreach ($blocks as $games) {
            foreach (array_count_values(array_merge(...$games)) as $count) {
                $repeats += max(0, (2 * $count) - 1 - count($games));
            }
        }

        return $repeats;
    }

    /**
     * @param list<array{int, int}> $open
     * @param array{int, int} $game
     *
     * @return list<array{int, int}>
     */
    private static function without(array $open, array $game): array
    {
        return array_values(array_filter($open, static fn(array $pair): bool => $pair !== $game));
    }

    /**
     * @return list<array{int, int}>
     */
    private function allPairs(): array
    {
        $pairs = [];

        for ($a = 1; $a <= count($this->clubs); ++$a) {
            for ($b = $a + 1; $b <= count($this->clubs); ++$b) {
                $pairs[] = [$a, $b];
            }
        }

        return $pairs;
    }

    /**
     * Adds the open games to the played ones (depth first, the preferred game first).
     *
     * @param list<array{int, int}> $played
     * @param list<array{int, int}> $open
     * @param int $repeats how often a player may still play twice in a row
     *
     * @return list<array{int, int}>|null null if not possible with that few repeats (or given up)
     */
    private function complete(array $played, array $open, int $repeats): ?array
    {
        if ([] === $open) {
            return $played;
        }

        if (++$this->steps > self::MAX_STEPS || $repeats < $this->unavoidableRepeats($open)) {
            return null;
        }

        $last = [] === $played ? [] : $played[count($played) - 1];
        $state = json_encode([$open, $last, $repeats], JSON_THROW_ON_ERROR);

        if (array_key_exists($state, $this->deadEnds)) {
            return null;
        }

        foreach ($this->candidates($played, $open) as $game) {
            $left = $repeats - count(array_intersect($game, $last));

            if ($left < 0) {
                continue;
            }

            $complete = $this->complete([...$played, $game], self::without($open, $game), $left);

            if (null !== $complete) {
                return $complete;
            }
        }

        $this->deadEnds[$state] = true;

        return null;
    }

    /**
     * The open games that may come next: of the first block with open games, the preferred one first – players with
     * the fewest games so far, then far apart in strength. The neighbours' games have a fixed order.
     *
     * @param list<array{int, int}> $played
     * @param non-empty-list<array{int, int}> $open
     *
     * @return list<array{int, int}>
     */
    private function candidates(array $played, array $open): array
    {
        $block = min(array_map($this->block(...), $open));
        $candidates = array_values(array_filter($open, fn(array $pair): bool => $this->block($pair) === $block));

        if (self::NEIGHBOURS === $block) {
            return [$candidates[count($candidates) - 1]];
        }

        $counts = array_count_values(array_merge(...$played));
        $rank =
            /**
             * @param array{int, int} $pair
             *
             * @return list<int>
             */
            static fn(array $pair): array => [
                ($counts[$pair[0]] ?? 0) + ($counts[$pair[1]] ?? 0),
                $pair[0] - $pair[1],
                $pair[0],
            ];
        usort($candidates, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));

        return $candidates;
    }

    /**
     * @param array{int, int} $pair
     */
    private function block(array $pair): int
    {
        [$a, $b] = $pair;

        return match (true) {
            null !== $this->clubs[$a - 1] && $this->clubs[$a - 1] === $this->clubs[$b - 1] => self::SAME_CLUB,
            1 === ($a % 2) && $b === ($a + 1) => self::NEIGHBOURS,
            default => self::OTHERS,
        };
    }
}
