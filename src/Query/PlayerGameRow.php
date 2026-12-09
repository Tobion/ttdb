<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\GameStatus;
use App\Entity\Competition;
use App\Entity\Game;
use App\Entity\Player;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupEntry;

/**
 * One game of a player (SPEC §2.5): a team game (own and opposing team, partner) or a tournament game,
 * opponents with their classification at the match date, result from the player's point of view.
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
        /** the partner's classification at the match date */
        public ?int $partnerClassification,
        public array $opponents,
        public bool $won,
        /** "3:1" from the player's point of view */
        public string $sets,
        /** set scores from the player's point of view, e.g. ["11:5", "9:11"] */
        public array $setScores,
    ) {}

    public function competition(): Competition
    {
        return $this->game->match->competition ?? $this->tournamentGroup()->round->competition;
    }

    /**
     * The team match, or for a tournament game the group: what the player's games are grouped by.
     */
    public function occasion(): TeamMatch|TournamentGroup
    {
        return $this->game->match ?? $this->tournamentGroup();
    }

    /**
     * A tournament game of a player with a status other than "played" in the round (SPEC §2.3): shown,
     * but counted for nobody.
     */
    public function isAnnulled(): bool
    {
        $group = $this->game->tournamentGroup;

        if (null === $group) {
            return false;
        }

        foreach ($this->game->players as $gamePlayer) {
            $membership = array_find(
                $group->entries->toArray(),
                static fn(TournamentGroupEntry $membership): bool => true === $gamePlayer
                    ->player
                    ?->id
                    ->equals($membership->entry->player->id),
            );

            if (!(true === $membership?->status->counts())) {
                return true;
            }
        }

        return false;
    }

    public function tournamentGroup(): TournamentGroup
    {
        return $this->game->tournamentGroup ?? throw new \LogicException('Not a tournament game.');
    }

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

    /**
     * Counted in the player's record: not a walkover and not annulled.
     */
    public function counts(): bool
    {
        return !$this->isWalkover() && !$this->isAnnulled();
    }
}
