<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupEntry;

/**
 * A tournament group as a row of a match list (home page, season schedule): its players and – once games
 * are entered – the first place, provisional until all games are entered.
 */
final readonly class GroupListItem
{
    /**
     * @param list<TournamentGroupEntry> $players by position
     * @param list<TournamentEntry> $winners first place (several when level after all tie-breaks)
     */
    public function __construct(
        public TournamentGroup $tournamentGroup,
        public \DateTimeImmutable $scheduledAt,
        public array $players,
        public array $winners,
        public bool $complete,
    ) {}

    public function hasResult(): bool
    {
        return [] !== $this->winners;
    }
}
