<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * The order of the games of a drawn group (SPEC §2.3), everyone against everyone in passes (Durchgänge): in each pass
 * every player plays once – with an odd number of players one sits out, each player once. The games of a pass can be
 * played at the same time, and nobody waits while a few others play a series of games among themselves.
 *
 * Of all ways to split the games into passes ({@see PassSplits}) and to order them, the one that best meets, in this
 * priority:
 *
 * 1. the games between players of the same club early: as many as possible in the first pass, then in the second, …;
 *    in their pass they come first;
 * 2. the games between neighbours in strength in the last pass: …, 5–6, 3–4 and 1–2 at the very end (keeping 1–2 last
 *    comes first, then 3–4, …). Neighbours of the same club are games of the same club (1.);
 * 3. as few players as possible play twice in a row (the last game of a pass and the first one of the next);
 * 4. the passes with players close in strength late ({@see GroupPairs::closeness()}).
 *
 * 3. and 4. are worked out by {@see SplitOrder}; within a pass the games between players far apart in strength come
 * first ({@see PassGameOrders}). The same clubs always give the same order.
 */
final class FairGameOrder
{
    private readonly GroupPairs $pairs;

    /** @var list<PossiblePass> */
    private readonly array $passes;

    /** @var list<list<int>> */
    private readonly array $splits;

    /** @var array<int, int> per possible pass: its place when all are sorted by key and closeness */
    private readonly array $ranks;

    /**
     * @param list<?string> $clubs
     */
    private function __construct(array $clubs)
    {
        $this->pairs = new GroupPairs($clubs);
        [$passes, $this->splits] = PassSplits::of($this->pairs->players + ($this->pairs->players % 2));
        $this->passes = array_map(fn(array $pairs): PossiblePass => new PossiblePass($pairs, $this->pairs), $passes);
        $sorted = array_keys($this->passes);
        usort(
            $sorted,
            fn(int $a, int $b): int => (
                [$this->passes[$a]->key, $this->passes[$a]->closeness] <=> [
                    $this->passes[$b]->key,
                    $this->passes[$b]->closeness,
                ]
            ),
        );
        $this->ranks = array_flip($sorted);
    }

    /**
     * @param list<?string> $clubs club of the player at each position, strongest first (null: no club)
     *
     * @return list<non-empty-list<array{int, int}>> the games of each pass in playing order: pairs of positions (1…n),
     *                                               the stronger player first
     */
    public static function passes(array $clubs): array
    {
        return count($clubs) < 2 ? [] : new self($clubs)->best();
    }

    /**
     * @param list<?string> $clubs club of the player at each position, strongest first (null: no club)
     *
     * @return list<array{int, int}> pairs of positions (1…n), the stronger player first
     */
    public static function pairs(array $clubs): array
    {
        return array_merge(...self::passes($clubs));
    }

    /**
     * @return list<non-empty-list<array{int, int}>>
     */
    private function best(): array
    {
        // 1. and 2.: the passes of each split sorted, the splits with the best result kept.
        $best = null;
        $tied = [];

        foreach ($this->splits as $split) {
            usort($split, fn(int $a, int $b): int => $this->ranks[$a] <=> $this->ranks[$b]);
            $sorted = array_map(fn(int $pass): PossiblePass => $this->passes[$pass], $split);
            $key = $this->sequenceKey($sorted);

            if (null === $best || $key < $best) {
                $best = $key;
                $tied = [];
            }

            if ($key === $best && [] !== $sorted) {
                $tied[] = [$sorted, self::closeness($sorted)];
            }
        }

        // 3. and 4.: sorted passes are the closest possible order, so the splits are tried from the closest one until
        // one without repeats is found that none of the rest can beat.
        usort($tied, static fn(array $a, array $b): int => $b[1] <=> $a[1]);
        $order = new SplitOrder($this->pairs, new PassGameOrders($this->pairs));
        $result = null;

        foreach ($tied as [$split, $bound]) {
            if (null !== $result && 0 === $result[0][0] && $bound <= -$result[0][1]) {
                break;
            }

            $candidate = $order->best($split);

            if (null === $result || $candidate[0] < $result[0]) {
                $result = $candidate;
            }
        }

        return null === $result ? [] : $result[1];
    }

    /**
     * Games of the same club in each pass (negative), then the pass of each neighbour pair (negative: late is better).
     *
     * @param list<PossiblePass> $split
     *
     * @return list<int>
     */
    private function sequenceKey(array $split): array
    {
        $key = array_map(static fn(PossiblePass $pass): int => $pass->key[0], $split);

        foreach (array_keys($this->pairs->neighbours) as $neighbour) {
            foreach ($split as $position => $pass) {
                if (1 !== ($pass->key[$neighbour + 1] ?? 0)) {
                    continue;
                }

                $key[] = -$position;
            }
        }

        return $key;
    }

    /**
     * @param list<PossiblePass> $split
     */
    private static function closeness(array $split): int
    {
        $closeness = 0;

        foreach ($split as $position => $pass) {
            $closeness += ($position + 1) * $pass->closeness;
        }

        return $closeness;
    }
}
