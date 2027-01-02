<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupEntry;

/**
 * A tournament group as a row of a match list (home page, season schedule): its players – once games are entered
 * in the order of the group table with their rank, provisional until all games are entered.
 */
final readonly class GroupListItem
{
    /**
     * @param list<TournamentGroupEntry> $players by rank once games are entered, else by position
     * @param array<string, ?int> $ranks by entry id (RFC 4122), empty without games; null: the player's games are
     *                                   annulled; equal ranks when level after all tie-breaks
     */
    public function __construct(
        public TournamentGroup $tournamentGroup,
        public \DateTimeImmutable $scheduledAt,
        public array $players,
        public array $ranks,
        public bool $complete,
    ) {}

    public function hasResult(): bool
    {
        return [] !== $this->ranks;
    }

    public function rankOf(TournamentGroupEntry $player): ?int
    {
        return $this->ranks[$player->entry->id->toRfc4122()] ?? null;
    }
}
