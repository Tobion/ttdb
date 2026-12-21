<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\AppUser;
use App\Entity\Player;

/**
 * What still refers to a person: a person can only be deleted when nothing does (see {@see PersonDeletion}).
 */
final readonly class PersonUses
{
    public function __construct(
        public ?Player $player,
        public ?AppUser $account,
        public int $captaincies,
    ) {}

    public function none(): bool
    {
        return null === $this->player && null === $this->account && 0 === $this->captaincies;
    }
}
