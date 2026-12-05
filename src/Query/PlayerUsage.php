<?php

declare(strict_types=1);

namespace App\Query;

/**
 * Player usage of a team: players (regular players first, then substitutes) and doubles pairs.
 */
final readonly class PlayerUsage
{
    /**
     * @param list<PlayerUsageRow> $players
     * @param list<DoublesPairRow> $doubles
     */
    public function __construct(
        public array $players,
        public array $doubles,
    ) {}

    /**
     * @return list<PlayerUsageRow>
     */
    public function regulars(): array
    {
        return array_values(array_filter($this->players, static fn(PlayerUsageRow $row): bool => $row->regular));
    }

    /**
     * @return list<PlayerUsageRow>
     */
    public function substitutes(): array
    {
        return array_values(array_filter($this->players, static fn(PlayerUsageRow $row): bool => !$row->regular));
    }
}
