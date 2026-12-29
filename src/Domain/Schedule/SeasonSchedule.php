<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Entity\Season;
use App\Entity\TeamMatch;
use App\Form\Schedule\ScheduleFilter;
use App\Repository\TeamMatchRepository;
use App\Repository\TournamentGroupRepository;

/**
 * The season schedule: league and cup matches and tournament groups in one list.
 */
final readonly class SeasonSchedule
{
    public function __construct(
        private TeamMatchRepository $matches,
        private TournamentGroupRepository $groups,
        private MatchListItems $items,
    ) {}

    /**
     * @return list<TeamMatch|GroupListItem> by date (matches without date last)
     */
    public function of(Season $season, ScheduleFilter $filter): array
    {
        return MatchListItems::byDate([
            ...$this->matches->findForSchedule($season, $filter),
            ...array_map($this->items->ofGroup(...), $this->groups->findForSchedule($season, $filter)),
        ]);
    }
}
