<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Domain\Tournament\GroupStanding;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\Season;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;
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
        private TournamentScoring $scoring,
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
            $item = $this->item($group);
            $groups[match (true) {
                $item->scheduledAt >= $now => 'upcoming',
                $item->hasResult() => 'results',
                default => 'awaiting',
            }][] = $item;
        }

        return new CurrentMatchLists(
            array_reverse(self::byDate([
                ...$this->matches->findResultsBetween($seasons, $from, $now),
                ...$groups['results'],
            ])),
            self::byDate([...$this->matches->findAwaitingResult($seasons, $now), ...$groups['awaiting']]),
            self::byDate([...$this->matches->findOpenBetween($seasons, $now, $to), ...$groups['upcoming']]),
        );
    }

    private function item(TournamentGroup $group): GroupListItem
    {
        $scheduledAt = $group->scheduledAt ?? throw new \LogicException('Only scheduled groups are listed.');
        $winners = [];

        if (!$group->games->isEmpty()) {
            $first = array_map(
                static fn(GroupStanding $standing): string => $standing->entry,
                array_filter($this->scoring->groupTable($group), static fn(GroupStanding $s): bool => 1 === $s->rank),
            );

            foreach ($group->byPosition() as $membership) {
                if (!in_array($membership->entry->id->toRfc4122(), $first, strict: true)) {
                    continue;
                }

                $winners[] = $membership->entry;
            }
        }

        return new GroupListItem(
            $group,
            $scheduledAt,
            $group->byPosition(),
            $winners,
            TournamentScoring::isComplete($group),
        );
    }

    /**
     * @param list<TeamMatch|GroupListItem> $items all scheduled
     *
     * @return list<TeamMatch|GroupListItem> oldest first
     */
    private static function byDate(array $items): array
    {
        usort(
            $items,
            static fn(TeamMatch|GroupListItem $a, TeamMatch|GroupListItem $b): int => (
                self::dateOf($a) <=> self::dateOf($b)
            ),
        );

        return $items;
    }

    private static function dateOf(TeamMatch|GroupListItem $item): \DateTimeImmutable
    {
        return $item->scheduledAt ?? throw new \LogicException('The lists only hold scheduled matches.');
    }
}
