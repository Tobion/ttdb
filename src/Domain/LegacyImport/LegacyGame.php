<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * A game as stored by the old app (`Spielresultate`): the licence numbers of both sides and the set counts
 * from the home side's view. Only played games were stored, in the order they were entered.
 */
final readonly class LegacyGame
{
    /**
     * @param list<int> $home licence numbers (one for singles, two for doubles)
     * @param list<int> $away
     */
    public function __construct(
        public array $home,
        public array $away,
        public int $homeSets,
        public int $awaySets,
    ) {}

    public function isDoubles(): bool
    {
        return count($this->home) > 1;
    }
}
