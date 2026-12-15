<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Club;
use App\Entity\MatchGroup;
use App\Entity\Season;
use App\Repository\SeasonRepository;
use App\Repository\TypedResultsTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The club history (SPEC §2.2): per season the club's league teams with category and final rank, promotion
 * and relegation compared with the next season, and the titles – league group wins (category A: Regionalmeister,
 * WR 16) once the group is finished, cup wins ({@see ClubCupTitles}).
 */
final readonly class ClubHistoryQuery
{
    use TypedResultsTrait;

    private const string LEAGUE_TEAMS = <<<'SQL'
        SELECT t.id, t.number, t.withdrawn_at, c.season_id, cat.name AS category, t.group_id
        FROM team t
        JOIN competition c ON c.id = t.competition_id
        JOIN category cat ON cat.id = t.category_id
        WHERE t.club_id = :club AND c.type = 'league'
        ORDER BY c.id
        SQL;

    public function __construct(
        private Connection $connection,
        private EntityManagerInterface $entityManager,
        private SeasonRepository $seasons,
        private StandingsQuery $standings,
        private FinishedGroups $finishedGroups,
        private ClubCupTitles $cupTitles,
    ) {}

    public function forClub(Club $club): ClubHistory
    {
        $rows = $this->connection->fetchAllAssociative(self::LEAGUE_TEAMS, ['club' => $club->id->toRfc4122()]);
        $groups = $this->groups($rows);
        $ranks = $this->ranks($groups);
        $finished = array_map(
            static fn(MatchGroup $group): string => $group->id->toRfc4122(),
            $this->finishedGroups->of(array_values($groups)),
        );
        $seasons = [];
        $leagueTitles = [];

        foreach ($rows as $row) {
            $group = null === $row['group_id'] ? null : (string) $row['group_id'];
            $rank = null === $group ? null : $ranks[(string) $row['id']] ?? null;
            $category = self::shortCategory((string) $row['category']);
            // Several league competitions in a season (2009/10: a second phase): one entry each, in order.
            $seasons[(string) $row['season_id']][(int) $row['number']][] = new ClubHistoryCell(
                (string) $row['id'],
                $group,
                $category,
                self::level($category),
                $rank,
                null !== $row['withdrawn_at'],
            );

            if (1 === $rank && in_array($group, $finished, strict: true)) {
                $leagueTitles[$category][] = (string) $row['season_id'];
            }
        }

        // The club's region's seasons: a team moves up or down from one of them to the next (SPEC §2.9).
        $all = $this->seasons->findOfRegion($club->region);
        $ordered = self::ordered($seasons, $all);

        return new ClubHistory(ClubHistory::withMoves($ordered), [
            ...self::leagueTitles($leagueTitles, $all),
            ...$this->cupTitles->of($club),
        ]);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, MatchGroup> by id
     */
    private function groups(array $rows): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn(array $row): ?string => null
            === $row['group_id']
                ? null
                : (string) $row['group_id'], $rows))));
        $groups = [];

        if ([] === $ids) {
            return [];
        }

        // With category and competition: the standings need the competition's format of every group.
        $query = $this->entityManager
            ->createQueryBuilder()
            ->select('g', 'category', 'competition')
            ->from(MatchGroup::class, 'g')
            ->join('g.category', 'category')
            ->join('category.competition', 'competition')
            ->andWhere('g.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery();

        foreach (self::resultsOf($query->getResult(), MatchGroup::class) as $group) {
            $groups[$group->id->toRfc4122()] = $group;
        }

        return $groups;
    }

    /**
     * @param array<string, MatchGroup> $groups
     *
     * @return array<string, int> rank by team id, for teams that played
     */
    private function ranks(array $groups): array
    {
        $ranks = [];

        foreach ($this->standings->forGroups(array_values($groups)) as $standings) {
            foreach ($standings as $entry) {
                if ($entry->totals->played <= 0) {
                    continue;
                }

                $ranks[$entry->team->id->toRfc4122()] = $entry->rank;
            }
        }

        return $ranks;
    }

    /**
     * @param array<string, array<int, list<ClubHistoryCell>>> $bySeason
     * @param list<Season> $all all seasons, newest first
     *
     * @return list<array{season: Season, teams: array<int, list<ClubHistoryCell>>}> newest first
     */
    private static function ordered(array $bySeason, array $all): array
    {
        $result = [];

        foreach ($all as $season) {
            $teams = $bySeason[$season->id->toRfc4122()] ?? null;

            if (null !== $teams) {
                ksort($teams);
                $result[] = ['season' => $season, 'teams' => $teams];
            }
        }

        return $result;
    }

    /**
     * @param array<string, list<string>> $titles season ids by category
     * @param list<Season> $all all seasons, newest first
     *
     * @return list<array{competition: string, category: string, regional: bool, seasons: list<string>}>
     */
    private static function leagueTitles(array $titles, array $all): array
    {
        $names = [];

        // Newest first, like the table
        foreach ($all as $season) {
            $names[$season->id->toRfc4122()] = $season->name;
        }

        $order = array_flip(array_keys($names));

        ksort($titles);
        $result = [];

        foreach ($titles as $category => $seasonIds) {
            usort($seasonIds, static fn(string $a, string $b): int => ($order[$a] ?? 0) <=> ($order[$b] ?? 0));
            $result[] = [
                'competition' => 'league',
                'category' => $category,
                'regional' => 'A' === $category,
                'seasons' => array_values(array_map(static fn(string $id): string => $names[$id] ?? '', $seasonIds)),
            ];
        }

        return $result;
    }

    /**
     * The level of a category by its letter, comparable across competitions (A = 1, B = 2, …); the sort of a
     * category only orders the categories of one competition.
     */
    public static function level(string $category): int
    {
        return '' === $category ? 99 : max(1, ord(strtoupper($category)) - ord('A') + 1);
    }

    /**
     * "Kategorie A" → "A".
     */
    public static function shortCategory(string $name): string
    {
        return (string) preg_replace(pattern: '/^Kategorie\s+/u', replacement: '', subject: $name);
    }
}
