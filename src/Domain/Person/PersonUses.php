<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\AppUser;
use App\Entity\Player;
use App\Entity\Team;

/**
 * What still refers to a person: a person can only be deleted when nothing does (see {@see PersonDeletion}).
 */
final readonly class PersonUses
{
    /**
     * @param list<Team> $captainOf the teams the person is captain of, newest season first
     */
    public function __construct(
        public ?Player $player,
        public ?AppUser $account,
        public array $captainOf,
    ) {}

    public function none(): bool
    {
        return null === $this->player && null === $this->account && [] === $this->captainOf;
    }
}
