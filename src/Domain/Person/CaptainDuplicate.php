<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\Person;
use App\Entity\Team;

/**
 * A person entered twice (same first name, last name and e-mail): once as player, once only as captain of teams
 * – mostly from the legacy import, where officials and players were linked by name in the same season only.
 */
final readonly class CaptainDuplicate
{
    /**
     * @param list<Team> $teams the teams the duplicate is captain of
     */
    public function __construct(
        public Person $player,
        public Person $duplicate,
        public array $teams,
        public bool $duplicateHasAccount,
    ) {}
}
