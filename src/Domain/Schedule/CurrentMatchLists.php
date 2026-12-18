<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Entity\TeamMatch;

/**
 * The home page's match lists (see CurrentMatches).
 */
final readonly class CurrentMatchLists
{
    /**
     * @param list<TeamMatch|GroupListItem> $results of the last days, newest first
     * @param list<TeamMatch|GroupListItem> $awaitingResult played without a result, oldest first
     * @param list<TeamMatch|GroupListItem> $upcoming of the next days, soonest first
     */
    public function __construct(
        public array $results,
        public array $awaitingResult,
        public array $upcoming,
    ) {}
}
