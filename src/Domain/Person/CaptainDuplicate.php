<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\AppUser;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Team;

/**
 * A person entered several times (same first name, last name and e-mail): once for the player, once or more only
 * as captain of teams – mostly from the legacy import, where officials and players were linked by name in the same season only.
 * The captain's record has the contact data, so it is kept: the player (and anything else of the player's record)
 * moves to one of them, and the other records are deleted.
 */
final readonly class CaptainDuplicate
{
    /**
     * @param non-empty-list<Person> $removed the player's record and further captain records, deleted on merge
     * @param list<Team> $teams the teams the records are captain of
     * @param ?string $problem why the case is left alone (null: it can be merged)
     */
    public function __construct(
        public Person $kept,
        public array $removed,
        public Player $player,
        public array $teams,
        public ?AppUser $movingAccount,
        public ?string $problem,
    ) {}
}
