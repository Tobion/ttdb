<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Match\GameResult;
use App\Domain\Match\Side;

/**
 * The match totals stored by the old app (`MMPunkt`/`MMsatz`, `MCPunkt`/`MCSatz`): games and sets won by
 * each side, walkovers counted as 3:0.
 */
final readonly class LegacyTotals
{
    public function __construct(
        public int $homeGames,
        public int $awayGames,
        public int $homeSets,
        public int $awaySets,
    ) {}

    /**
     * Games and sets of the results, counted like the old app (walkovers 3:0).
     *
     * @param array<int, GameResult> $results
     */
    public static function of(array $results): self
    {
        $winners = array_map(static fn(GameResult $result): ?Side => $result->winner(), $results);

        return new self(
            count(array_keys($winners, Side::Home, strict: true)),
            count(array_keys($winners, Side::Away, strict: true)),
            array_sum(array_map(static fn(GameResult $result): int => $result->homeSets, $results)),
            array_sum(array_map(static fn(GameResult $result): int => $result->awaySets, $results)),
        );
    }

    public function equals(self $other): bool
    {
        return (
            [$this->homeGames, $this->awayGames, $this->homeSets, $this->awaySets] === [
                $other->homeGames,
                $other->awayGames,
                $other->homeSets,
                $other->awaySets,
            ]
        );
    }
}
