<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\GameStatus;
use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Team;
use App\Entity\TeamMatch;

/**
 * One game of a player (SPEC §2.5): own and opposing team, partner, opponents with their classification
 * at the match date, result from the player's point of view.
 */
final readonly class PlayerGameRow
{
    /**
     * @param list<array{player: ?Player, classification: ?int}> $opponents null player = unknown player
     * @param list<string> $setScores
     */
    public function __construct(
        public Game $game,
        public ?Team $ownTeam,
        public ?Team $opponentTeam,
        public bool $doubles,
        /** doubles partner; null = unknown player (or nobody, see $partnerAbsent) */
        public ?Player $partner,
        public bool $partnerAbsent,
        public array $opponents,
        public bool $won,
        /** "3:1" from the player's point of view */
        public string $sets,
        /** set scores from the player's point of view, e.g. ["11:5", "9:11"] */
        public array $setScores,
    ) {}

    public function teamMatch(): TeamMatch
    {
        return $this->game->match ?? throw new \LogicException('A team game has a match.');
    }

    /**
     * Won or lost without playing: listed, but not counted in the record.
     */
    public function isWalkover(): bool
    {
        return GameStatus::Walkover === $this->game->status;
    }
}
