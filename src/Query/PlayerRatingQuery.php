<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Rating\EloRangeTable;
use App\Domain\Rating\EloRangeTables;
use App\Entity\Player;
use App\Entity\Season;
use App\Repository\SeasonRepository;
use Doctrine\DBAL\Connection;

/**
 * A player's Elo rating (SPEC §2.5): the value in a season for the player page, the history across all seasons
 * for the career page.
 */
final readonly class PlayerRatingQuery
{
    public function __construct(
        private Connection $connection,
        private EloRangeTables $rangeTables,
        private SeasonRepository $seasons,
    ) {}

    /**
     * The rating after the player's last day in the season (null without games in the season).
     */
    public function inSeason(Player $player, Season $season): ?int
    {
        $rating = $this->connection->fetchOne('SELECT rating FROM rating_day WHERE player_id = ? AND season_id = ? ORDER BY day DESC LIMIT 1', [
            $player->id->toRfc4122(),
            $season->id->toRfc4122(),
        ]);

        return false === $rating ? null : (int) $rating;
    }

    /**
     * The history as a graph, with the classification bands of the newest season's Elo ranges.
     */
    public function graph(Player $player): ?RatingGraph
    {
        $points = $this->points($player);

        if ([] === $points) {
            return null;
        }

        $latest = $this->seasons->findCurrent() ?? $this->seasons->findAllNewestFirst()[0] ?? null;

        return new RatingGraph(
            $points,
            null === $latest ? EloRangeTable::stt() : $this->rangeTables->forSeason($latest),
        );
    }

    /**
     * @return list<CareerSeason> newest first
     */
    public function seasons(Player $player): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT rd.season_id,
                       (array_agg(rd.rating_before ORDER BY rd.day))[1] AS rating_before,
                       (array_agg(rd.rating ORDER BY rd.day DESC))[1] AS rating,
                       sum(rd.games) AS games, sum(rd.wins) AS wins,
                       (SELECT c.value FROM classification c JOIN season s ON s.id = c.season_id
                        WHERE c.player_id = rd.player_id AND c.season_id = rd.season_id AND c.valid_from <= s.ends_on
                        ORDER BY c.set_at DESC, c.id DESC LIMIT 1) AS classification
                FROM rating_day rd
                WHERE rd.player_id = ?
                GROUP BY rd.season_id, rd.player_id
                SQL,
            [$player->id->toRfc4122()],
        );
        $tables = $this->rangeTables->all();
        $result = [];

        foreach ($rows as $row) {
            $season = $this->seasons->find((string) $row['season_id']);

            if (null === $season) {
                continue;
            }

            $rating = (int) $row['rating'];
            $result[] = new CareerSeason(
                $season,
                (int) $row['rating_before'],
                $rating,
                (int) $row['games'],
                (int) $row['wins'],
                null === $row['classification'] ? null : (int) $row['classification'],
                ($tables[$season->id->toRfc4122()] ?? EloRangeTable::stt())->classificationOf($rating),
            );
        }

        usort(
            $result,
            static fn(CareerSeason $a, CareerSeason $b): int => $b->season->startsOn <=> $a->season->startsOn,
        );

        return $result;
    }

    /**
     * @return list<RatingPoint>
     */
    private function points(Player $player): array
    {
        $points = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT rd.day, s.name AS season, rd.rating_before, rd.rating, rd.games, rd.wins, rd.reset
            FROM rating_day rd JOIN season s ON s.id = rd.season_id
            WHERE rd.player_id = ? ORDER BY rd.day',
            [$player->id->toRfc4122()],
        ) as $row) {
            $points[] = new RatingPoint(
                new \DateTimeImmutable((string) $row['day']),
                (string) $row['season'],
                (int) $row['rating_before'],
                (int) $row['rating'],
                (int) $row['games'],
                (int) $row['wins'],
                true === $row['reset'],
            );
        }

        return $points;
    }
}
