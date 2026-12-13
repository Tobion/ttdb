<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Club\ClubLogoStorage;
use App\Repository\RegionRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Search for clubs and players by name (SPEC §4.2): case- and accent-insensitive, every query word must
 * match the start of a word of the name. Uses `search_normalize()` and the trigram indexes of the
 * search migration.
 */
final readonly class SearchQuery
{
    public const int MIN_LENGTH = 2;
    private const int MAX_LENGTH = 100;
    private const int MAX_WORDS = 5;

    public function __construct(
        private Connection $connection,
        private RegionRepository $regions,
    ) {}

    public function search(string $query, int $clubLimit, int $playerLimit): SearchResults
    {
        $words = self::words($query);

        if ([] === $words) {
            return new SearchResults([], [], false, [], false);
        }

        $clubs = $this->clubs($words, $clubLimit + 1);
        $players = $this->players($words, $playerLimit + 1);

        return new SearchResults(
            $words,
            array_slice($clubs, offset: 0, length: $clubLimit),
            count($clubs) > $clubLimit,
            array_slice($players, offset: 0, length: $playerLimit),
            count($players) > $playerLimit,
        );
    }

    /**
     * The query split into words (whitespace and hyphens), at most 5; empty if shorter than 2 characters.
     *
     * @return list<string>
     */
    public static function words(string $query): array
    {
        $query = trim(mb_substr($query, start: 0, length: self::MAX_LENGTH));

        if (mb_strlen($query) < self::MIN_LENGTH) {
            return [];
        }

        $words = preg_split('/[\s\-]+/u', $query, flags: PREG_SPLIT_NO_EMPTY);

        return array_slice(false === $words ? [] : $words, offset: 0, length: self::MAX_WORDS);
    }

    /**
     * @param list<string> $words
     *
     * @return list<ClubSearchHit>
     */
    private function clubs(array $words, int $limit): array
    {
        [$condition, $parameters] = self::condition("c.name || ' ' || c.short_name", $words);
        $rows = $this->connection->fetchAllAssociative(
            "SELECT c.id, c.name, c.slug, c.logo FROM club c WHERE {$condition} ORDER BY c.name LIMIT {$limit}",
            $parameters,
        );
        $teams = $this->currentLeagueTeams(array_map(static fn(array $row): string => (string) $row['id'], $rows));

        return array_map(
            static fn(array $row): ClubSearchHit => new ClubSearchHit(
                (string) $row['id'],
                (string) $row['name'],
                (string) $row['slug'],
                null === $row['logo'] ? null : ClubLogoStorage::publicUrl((string) $row['logo']),
                $teams[(string) $row['id']] ?? [],
            ),
            $rows,
        );
    }

    /**
     * Players with at least one registration and their latest one; current season first.
     *
     * @param list<string> $words
     *
     * @return list<PlayerSearchHit>
     */
    private function players(array $words, int $limit): array
    {
        [$condition, $parameters] = self::condition("pe.first_name || ' ' || pe.last_name", $words);
        $rows = $this->connection->fetchAllAssociative(<<<SQL
            SELECT pl.id, pe.first_name || ' ' || pe.last_name AS name, latest.club, latest.season, latest.region,
                latest.is_current
            FROM person pe
            JOIN player pl ON pl.person_id = pe.id
            JOIN LATERAL (
                SELECT c.short_name AS club, s.name AS season, rg.short_name AS region, s.is_current
                FROM player_registration r
                JOIN season s ON s.id = r.season_id
                JOIN region rg ON rg.id = s.region_id
                JOIN club c ON c.id = r.club_id
                WHERE r.player_id = pl.id
                ORDER BY s.starts_on DESC
                LIMIT 1
            ) latest ON TRUE
            WHERE {$condition}
            ORDER BY latest.is_current DESC, pe.last_name, pe.first_name, pl.id
            LIMIT {$limit}
            SQL, $parameters);

        // "Zürich 2027/28" with several regions (SPEC §2.9).
        $withRegion = $this->regions->hasSeveral();

        return array_map(
            static fn(array $row): PlayerSearchHit => new PlayerSearchHit(
                (string) $row['id'],
                (string) $row['name'],
                (string) $row['club'],
                ($withRegion ? (string) $row['region'] . ' ' : '') . (string) $row['season'],
                true === $row['is_current'],
            ),
            $rows,
        );
    }

    /**
     * @param list<string> $clubIds
     *
     * @return array<string, list<array{name: string, slug: string, season: string}>> by club id
     */
    private function currentLeagueTeams(array $clubIds): array
    {
        if ([] === $clubIds) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT t.club_id, c.short_name || ' ' || COALESCE(co.team_prefix, '') || t.number AS name, t.slug, s.slug AS season
            FROM team t
            JOIN club c ON c.id = t.club_id
            JOIN competition co ON co.id = t.competition_id
            JOIN season s ON s.id = co.season_id
            WHERE t.club_id IN (:clubs) AND s.is_current AND co.type = 'league'
            ORDER BY t.number
            SQL, ['clubs' => $clubIds], ['clubs' => ArrayParameterType::STRING]);
        $teams = [];

        foreach ($rows as $row) {
            $teams[(string) $row['club_id']][] = [
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
                'season' => (string) $row['season'],
            ];
        }

        return $teams;
    }

    /**
     * Every word must match the start of a word of the normalised text.
     *
     * @param list<string> $words
     *
     * @return array{string, array<string, string>}
     */
    private static function condition(string $text, array $words): array
    {
        $conditions = [];
        $parameters = [];

        foreach ($words as $index => $word) {
            $parameter = 'word' . $index;
            $conditions[] = sprintf(
                "(search_normalize(%1\$s) LIKE search_normalize(:%2\$s) || '%%'"
                . " OR search_normalize(%1\$s) LIKE '%% ' || search_normalize(:%2\$s) || '%%')",
                $text,
                $parameter,
            );
            $parameters[$parameter] = addcslashes($word, characters: '\\%_');
        }

        return [implode(' AND ', $conditions), $parameters];
    }
}
