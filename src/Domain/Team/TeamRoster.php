<?php

declare(strict_types=1);

namespace App\Domain\Team;

use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\Team;
use App\Repository\TeamRepository;

/**
 * Sets the players of a team: league teams 3 regular players (WR 12.2), cup teams 2 players (WR 19).
 * A player belongs to at most one team per competition (regular player of one league team, WR 12;
 * one cup team, WR 20.2).
 */
final readonly class TeamRoster
{
    public function __construct(
        private TeamRepository $teams,
    ) {}

    /**
     * @param list<Player> $players in order
     *
     * @throws PlayerInOtherTeam
     */
    public function assign(Team $team, array $players): void
    {
        $this->ensureAvailable($team->competition, $players, $team);
        $team->replacePlayers($players);
    }

    /**
     * @param list<Player> $players
     *
     * @throws PlayerInOtherTeam if a player belongs to another team of the competition
     */
    public function ensureAvailable(Competition $competition, array $players, ?Team $team = null): void
    {
        foreach ($players as $player) {
            $other = $this->teams->findTeamOfPlayer($competition, $player);

            if (null !== $other && (null === $team || !$other->id->equals($team->id))) {
                throw new PlayerInOtherTeam($player, $other);
            }
        }
    }
}
