<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Player\CurrentClassification;
use App\Domain\Rating\EloRangeTable;
use App\Domain\Rating\EloRangeTables;
use App\Entity\Player;
use App\Entity\Season;
use App\Repository\ClassificationRepository;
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
        private ClassificationRepository $classifications,
    ) {}

    /**
     * The rating after the player's last day in the season and the change over the season (from the rating
     * before their first day; null without games in the season).
     *
     * With the classification the rating maps to by the season's Elo ranges and that range.
     *
     * @return ?array{rating: int, change: int, classification: int, min: ?int, max: ?int}
     */
    public function inSeason(Player $player, Season $season): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT (array_agg(rating ORDER BY day DESC))[1] AS rating, (array_agg(rating_before ORDER BY day))[1] AS before
            FROM rating_day WHERE player_id = ? AND season_id = ? HAVING count(*) > 0',
            [$player->id->toRfc4122(), $season->id->toRfc4122()],
        );

        if (false === $row) {
            return null;
        }

        $rating = (int) $row['rating'];
        $ranges = $this->rangeTables->forSeason($season);
        $classification = $ranges->classificationOf($rating);
        [$min, $max] = $ranges->range($classification);

        return [
            'rating' => $rating,
            'change' => $rating - (int) $row['before'],
            'classification' => $classification,
            'min' => $min,
            'max' => $max,
        ];
    }

    /**
     * The player's newest rating (after their last day in any season) and the classification it maps to by the
     * Elo ranges of the newest current season, as the bands of the graph; null without any rating day.
     *
     * @return ?array{rating: int, day: \DateTimeImmutable, season: string, classification: int, min: ?int, max: ?int}
     */
    public function latest(Player $player): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT rd.rating, rd.day, s.name AS season
            FROM rating_day rd JOIN season s ON s.id = rd.season_id
            WHERE rd.player_id = ? ORDER BY rd.day DESC LIMIT 1',
            [$player->id->toRfc4122()],
        );

        if (false === $row) {
            return null;
        }

        $rating = (int) $row['rating'];
        $newest = $this->seasons->findNewestCurrent();
        $ranges = null === $newest ? EloRangeTable::stt() : $this->rangeTables->forSeason($newest);
        $classification = $ranges->classificationOf($rating);
        [$min, $max] = $ranges->range($classification);

        return [
            'rating' => $rating,
            'day' => new \DateTimeImmutable((string) $row['day']),
            'season' => (string) $row['season'],
            'classification' => $classification,
            'min' => $min,
            'max' => $max,
        ];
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

        $latest = $this->seasons->findNewestCurrent();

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
                SELECT season_id, min(day) AS first_day,
                       (array_agg(rating_before ORDER BY day))[1] AS rating_before,
                       (array_agg(rating ORDER BY day DESC))[1] AS rating,
                       sum(games) AS games, sum(wins) AS wins
                FROM rating_day
                WHERE player_id = ?
                GROUP BY season_id
                SQL,
            [$player->id->toRfc4122()],
        );
        // Global history (SPEC §2.9): in effect on the season's first game and on its last day.
        $classifications = $this->classifications->findForPlayers([$player]);

        $tables = $this->rangeTables->all();
        $result = [];

        foreach ($rows as $row) {
            $id = (string) $row['season_id'];
            $season = $this->seasons->find($id);

            if (null === $season) {
                continue;
            }

            $rating = (int) $row['rating'];
            $table = $tables[$id] ?? EloRangeTable::stt();
            $eloClassification = $table->classificationOf($rating);
            [$min, $max] = $table->range($eloClassification);
            $result[] = new CareerSeason(
                $season,
                CurrentClassification::effectiveOn(
                    new \DateTimeImmutable((string) $row['first_day']),
                    $classifications,
                )?->value,
                CurrentClassification::effectiveOn($season->endsOn, $classifications)?->value,
                (int) $row['rating_before'],
                $rating,
                (int) $row['games'],
                (int) $row['wins'],
                $eloClassification,
                $min,
                $max,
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
