<?php

declare(strict_types=1);

namespace App\Query;

final readonly class SearchResults
{
    /**
     * @param list<string> $words the normalised query words (empty: query too short)
     * @param list<ClubSearchHit> $clubs
     * @param list<PlayerSearchHit> $players
     */
    public function __construct(
        public array $words,
        public array $clubs,
        public bool $moreClubs,
        public array $players,
        public bool $morePlayers,
    ) {}

    public function isEmpty(): bool
    {
        return [] === $this->clubs && [] === $this->players;
    }
}
