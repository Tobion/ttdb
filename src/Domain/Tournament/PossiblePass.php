<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * One of the passes the games of a group can be split into ({@see FairGameOrder}): its games and how it ranks.
 */
final readonly class PossiblePass
{
    /** @var non-empty-list<array{int, int}> without the one sitting out */
    public array $games;

    /**
     * @var list<int> its games of the same club (negative), then 1 or 0 per neighbour pair: passes with the same key
     *                may swap places
     */
    public array $key;

    /** How close its players are in strength. */
    public int $closeness;

    /**
     * @param list<array{int, int}> $pairs pairs of positions, the stronger player first; an odd group's
     *                                               last position + 1 means sitting out
     */
    public function __construct(array $pairs, GroupPairs $group)
    {
        $games = array_values(array_filter($pairs, static fn(array $pair): bool => $pair[1] <= $group->players));
        \assert([] !== $games, description: 'every pass of two or more players has a game');
        $this->games = $games;
        $this->key = [
            -count(array_filter($games, $group->sameClub(...))),
            ...array_map(
                static fn(array $pair): int => (int) in_array($pair, $games, strict: true),
                $group->neighbours,
            ),
        ];
        $this->closeness = array_sum(array_map($group->closeness(...), $games));
    }
}
