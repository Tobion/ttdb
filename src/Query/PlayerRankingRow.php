<?php

declare(strict_types=1);

namespace App\Query;

/**
 * A player in the Elo ranking (SPEC §2.5).
 */
final readonly class PlayerRankingRow
{
    public function __construct(
        public string $player,
        public string $name,
        /** rank among the active players by Elo; null for inactive players */
        public ?int $rank,
        public int $rating,
        /** change over the last 12 months (since the first game if newer) */
        public int $trend,
        public int $highest,
        public \DateTimeImmutable $highestOn,
        public int $singles,
        public \DateTimeImmutable $lastPlayed,
        public ?string $club,
        public ?string $clubSlug,
        public ?int $classification,
        /** the classification the rating maps to by the current season's Elo ranges */
        public EloClass $eloClass,
    ) {}

    /**
     * Played in a season that started in the last two years (only active players have a rank).
     */
    public function active(): bool
    {
        return null !== $this->rank;
    }
}
