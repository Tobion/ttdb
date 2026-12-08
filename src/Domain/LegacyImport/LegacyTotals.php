<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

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
}
