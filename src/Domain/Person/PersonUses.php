<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\AppUser;
use App\Entity\Player;
use App\Entity\Team;

/**
 * What still refers to a person: a person can only be deleted when nothing does, except a player with nothing but
 * registrations (and classifications), which is deleted with it (see {@see PersonDeletion}).
 */
final readonly class PersonUses
{
    /**
     * @param list<Team> $captainOf the teams the person is captain of, newest season first
     * @param bool $playerTookPart whether the player is in a game, match line-up, team or tournament
     */
    public function __construct(
        public ?Player $player,
        public ?AppUser $account,
        public array $captainOf,
        public bool $playerTookPart = false,
    ) {}

    public function none(): bool
    {
        return null === $this->player && null === $this->account && [] === $this->captainOf;
    }

    /**
     * Nothing refers to the person but maybe a player with only registrations (deleted along).
     */
    public function deletable(): bool
    {
        return !$this->playerTookPart && null === $this->account && [] === $this->captainOf;
    }
}
