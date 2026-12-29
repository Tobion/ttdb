<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Entity\Season;
use App\Repository\TeamMatchRepository;
use App\Repository\TournamentGroupRepository;
use Psr\Clock\ClockInterface;

/**
 * The home page's match lists across the current seasons: league and cup matches and tournament groups of the
 * last and next 7 days, and everything played but still without a result.
 */
final readonly class CurrentMatches
{
    public const int DAYS = 7;

    public function __construct(
        private TeamMatchRepository $matches,
        private TournamentGroupRepository $groups,
        private MatchListItems $items,
        private ClockInterface $clock,
    ) {}

    /**
     * @param list<Season> $seasons
     */
    public function of(array $seasons): CurrentMatchLists
    {
        $now = $this->clock->now();
        $from = $now->modify(sprintf('-%d days', self::DAYS));
        $to = $now->modify(sprintf('+%d days', self::DAYS));
        $groups = ['results' => [], 'awaiting' => [], 'upcoming' => []];

        foreach ($this->groups->findForOverview($seasons, $from, $to) as $group) {
            $item = $this->items->ofGroup($group);
            $groups[match (true) {
                $item->scheduledAt >= $now => 'upcoming',
                $item->hasResult() => 'results',
                default => 'awaiting',
            }][] = $item;
        }

        return new CurrentMatchLists(
            array_reverse(MatchListItems::byDate([
                ...$this->matches->findResultsBetween($seasons, $from, $now),
                ...$groups['results'],
            ])),
            MatchListItems::byDate([...$this->matches->findAwaitingResult($seasons, $now), ...$groups['awaiting']]),
            MatchListItems::byDate([...$this->matches->findOpenBetween($seasons, $now, $to), ...$groups['upcoming']]),
        );
    }
}
