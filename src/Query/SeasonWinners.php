<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Competition\CompetitionType;
use App\Domain\Match\MatchStatus;
use App\Domain\Tournament\GroupStanding;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use App\Entity\TournamentEntry;
use App\Repository\TournamentGroupRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The winners on the season overview once decided: per league group the first of the standings when all of
 * its matches are finished (cancelled ones aside), per tournament category the winner of the final (the cup
 * winners come from {@see SeasonOverviewQuery}).
 */
final readonly class SeasonWinners
{
    public function __construct(
        private Connection $connection,
        private StandingsQuery $standings,
        private TournamentGroupRepository $tournamentGroups,
        private TournamentScoring $scoring,
    ) {}

    /**
     * @param list<Competition> $competitions the season's competitions with categories and groups
     *
     * @return array{groups: array<string, string>, tournament: array<string, list<TournamentEntry>>}
     *     winning team name by league group id, winners by tournament category id
     */
    public function of(array $competitions): array
    {
        $groups = [];
        $tournament = [];

        foreach ($competitions as $competition) {
            if (CompetitionType::Tournament === $competition->type) {
                $tournament += $this->tournamentWinners($competition);

                continue;
            }

            if (CompetitionType::League !== $competition->type) {
                continue;
            }

            foreach ($competition->categories as $category) {
                array_push($groups, ...$category->groups->getValues());
            }
        }

        return ['groups' => $this->groupWinners($groups), 'tournament' => $tournament];
    }

    /**
     * @param list<MatchGroup> $groups
     *
     * @return array<string, string>
     */
    private function groupWinners(array $groups): array
    {
        if ([] === $groups) {
            return [];
        }

        $finished = $this->connection->fetchFirstColumn(
            'SELECT group_id FROM team_match WHERE group_id IN (:groups) GROUP BY group_id
            HAVING COUNT(*) FILTER (WHERE status NOT IN (:done)) = 0 AND COUNT(*) FILTER (WHERE status IN (:finished)) > 0',
            [
                'groups' => array_map(static fn(MatchGroup $group): string => $group->id->toRfc4122(), $groups),
                'done' => [MatchStatus::Played->value, MatchStatus::Forfeit->value, MatchStatus::Cancelled->value],
                'finished' => [MatchStatus::Played->value, MatchStatus::Forfeit->value],
            ],
            [
                'groups' => ArrayParameterType::STRING,
                'done' => ArrayParameterType::STRING,
                'finished' => ArrayParameterType::STRING,
            ],
        );
        $decided = array_values(array_filter($groups, static fn(MatchGroup $group): bool => in_array(
            $group->id->toRfc4122(),
            $finished,
            strict: true,
        )));
        $winners = [];

        foreach ($this->standings->forGroups($decided) as $id => $standings) {
            if ([] === $standings) {
                continue;
            }

            $winners[$id] = $standings[0]->team->name;
        }

        return $winners;
    }

    /**
     * The winners of each category (rank 1 of the final), once the final is complete – categories without a
     * decided final are left out. The finals of all categories are loaded at once (season overview).
     *
     * @return array<string, list<TournamentEntry>> by category id
     */
    private function tournamentWinners(Competition $tournament): array
    {
        $rounds = $this->scoring->rounds($tournament);
        $finalRound = end($rounds);

        if (false === $finalRound || !$this->scoring->isFinal($finalRound)) {
            return [];
        }

        $winners = [];

        // With several final groups (as in 2008/09) the first one by name.
        foreach ($this->tournamentGroups->findPublishedByRoundWithResults($finalRound) as $final) {
            $category = $final->category->id->toRfc4122();

            if (
                array_key_exists($category, $winners)
                || !TournamentScoring::isComplete($final)
                || $final->games->isEmpty()
            ) {
                $winners[$category] ??= [];

                continue;
            }

            $entries = [];

            foreach ($final->entries as $membership) {
                $entries[$membership->entry->id->toRfc4122()] = $membership->entry;
            }

            $winners[$category] = array_values(array_map(
                static fn(GroupStanding $standing): TournamentEntry => $entries[$standing->entry],
                array_filter(
                    $this->scoring->groupTable($final),
                    static fn(GroupStanding $standing): bool => (
                        1 === $standing->rank
                        && array_key_exists($standing->entry, $entries)
                    ),
                ),
            ));
        }

        return array_filter($winners, static fn(array $first): bool => [] !== $first);
    }
}
