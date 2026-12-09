<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Competition\CompetitionType;
use App\Domain\Cup\CupBracket;
use App\Domain\Cup\CupProgress;
use App\Domain\Match\MatchStatus;
use App\Entity\Category;
use App\Entity\MatchGroup;
use App\Entity\Team;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

use function Symfony\Component\Translation\t;

/**
 * Where a club's teams stand (club page): a league team's rank in its group once it has played, a cup team's
 * placement or the round it reached. Withdrawn teams and teams without matches get none. Two queries for the
 * league standings, one for the cup brackets.
 */
final readonly class TeamPlacementQuery
{
    private const string CUP_MATCHES = <<<'SQL'
        SELECT m.category_id, m.cup_round, m.bracket_slot, m.home_team_id, m.away_team_id, m.status, m.home_games,
            m.away_games
        FROM team_match m
        WHERE m.category_id IN (:categories) AND m.cup_round IS NOT NULL
        SQL;

    public function __construct(
        private StandingsQuery $standings,
        private Connection $connection,
    ) {}

    /**
     * @param list<Team> $teams
     *
     * @return array<string, TeamPlacement> by team id
     */
    public function forTeams(array $teams): array
    {
        $active = array_values(array_filter($teams, static fn(Team $team): bool => null === $team->withdrawnAt));

        return [...$this->league($active), ...$this->cup($active)];
    }

    /**
     * @param list<Team> $teams
     *
     * @return array<string, TeamPlacement>
     */
    private function league(array $teams): array
    {
        $groups = [];

        foreach ($teams as $team) {
            if (!(CompetitionType::League === $team->competition->type && $team->group instanceof MatchGroup)) {
                continue;
            }

            $groups[$team->group->id->toRfc4122()] = $team->group;
        }

        $placements = [];

        foreach ([] === $groups ? [] : $this->standings->forGroups(array_values($groups)) as $groupId => $entries) {
            foreach ($entries as $entry) {
                if (0 === $entry->totals->played || !self::isOneOf($entry->team, $teams)) {
                    continue;
                }

                $placements[$entry->team->id->toRfc4122()] = new TeamPlacement(
                    $entry->rank . '.',
                    t('club.placement.league', ['%rank%' => $entry->rank, '%group%' => $groups[$groupId]->name]),
                );
            }
        }

        return $placements;
    }

    /**
     * @param list<Team> $teams
     *
     * @return array<string, TeamPlacement>
     */
    private function cup(array $teams): array
    {
        $cupTeams = array_values(array_filter(
            $teams,
            static fn(Team $team): bool => (
                CompetitionType::Cup === $team->competition->type
                && $team->category instanceof Category
            ),
        ));
        $categories = array_values(array_unique(array_map(
            static fn(Team $team): string => $team->category?->id->toRfc4122() ?? '',
            $cupTeams,
        )));

        if ([] === $categories) {
            return [];
        }

        $matches = [];
        $rows = $this->connection->fetchAllAssociative(
            self::CUP_MATCHES,
            ['categories' => $categories],
            ['categories' => ArrayParameterType::STRING],
        );

        foreach ($rows as $row) {
            $matches[(string) $row['category_id']][] = [
                'round' => (int) $row['cup_round'],
                'slot' => (int) $row['bracket_slot'],
                'home' => null === $row['home_team_id'] ? null : (string) $row['home_team_id'],
                'away' => null === $row['away_team_id'] ? null : (string) $row['away_team_id'],
                'finished' => in_array(
                    $row['status'],
                    [MatchStatus::Played->value, MatchStatus::Forfeit->value],
                    strict: true,
                ),
                'homeGames' => null === $row['home_games'] ? null : (int) $row['home_games'],
                'awayGames' => null === $row['away_games'] ? null : (int) $row['away_games'],
            ];
        }

        $placements = [];

        foreach ($cupTeams as $team) {
            $id = $team->id->toRfc4122();
            $progress = CupProgress::of($id, $matches[$team->category?->id->toRfc4122() ?? ''] ?? []);

            if (null !== $progress) {
                $placements[$id] = new TeamPlacement($progress->badge(), self::cupDescription($progress));
            }
        }

        return $placements;
    }

    private static function cupDescription(CupProgress $progress): \Symfony\Contracts\Translation\TranslatableInterface
    {
        if (null !== $progress->place) {
            return t('club.placement.cup_place', ['%place%' => $progress->place]);
        }

        $round = CupBracket::roundName($progress->round, $progress->rounds);

        return (
            $progress->out
                ? t('club.placement.cup_out', ['%round%' => $round])
                : t('club.placement.cup_in', ['%round%' => $round])
        );
    }

    /**
     * @param list<Team> $teams
     */
    private static function isOneOf(Team $team, array $teams): bool
    {
        foreach ($teams as $candidate) {
            if ($candidate->id->equals($team->id)) {
                return true;
            }
        }

        return false;
    }
}
