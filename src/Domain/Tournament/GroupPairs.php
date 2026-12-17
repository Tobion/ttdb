<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * What the order of a group's games needs to know about its pairings ({@see FairGameOrder}): who is of the same club,
 * who are neighbours in strength and how close two players are. Positions 1…n, strongest first.
 */
final readonly class GroupPairs
{
    public int $players;

    /** @var list<array{int, int}> the neighbours in strength not of the same club: 1–2, 3–4, … */
    public array $neighbours;

    /**
     * @param list<?string> $clubs club of the player at each position, strongest first (null: no club)
     */
    public function __construct(
        private array $clubs,
    ) {
        $this->players = count($clubs);
        $neighbours = [];

        for ($a = 1; $a < $this->players; $a += 2) {
            if ($this->sameClub([$a, $a + 1])) {
                continue;
            }

            $neighbours[] = [$a, $a + 1];
        }

        $this->neighbours = $neighbours;
    }

    /**
     * @param array{int, int} $pair
     */
    public function sameClub(array $pair): bool
    {
        $club = $this->clubs[$pair[0] - 1] ?? null;

        return null !== $club && $club === ($this->clubs[$pair[1] - 1] ?? null);
    }

    /**
     * How close the two players are in strength: (n − distance)², so one pair of neighbours weighs more than two pairs
     * of medium distance.
     *
     * @param array{int, int} $pair the stronger player first
     */
    public function closeness(array $pair): int
    {
        return ($this->players - ($pair[1] - $pair[0])) ** 2;
    }
}
