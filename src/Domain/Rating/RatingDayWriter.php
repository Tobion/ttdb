<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Writes the rating history of the open seasons ({@see \App\Entity\RatingDay}): only what changed – deletes
 * rows no longer computed, updates changed ones, inserts new ones.
 */
final readonly class RatingDayWriter
{
    private const int BATCH = 500;

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @param list<string> $seasons
     * @param list<RatingDayResult> $days
     */
    public function write(array $seasons, array $days): void
    {
        if ([] === $seasons) {
            return;
        }

        $existing = $this->existing($seasons);
        $inserts = [];

        foreach ($days as $day) {
            $row = $existing[$day->key()] ?? null;
            unset($existing[$day->key()]);

            if (null === $row) {
                $inserts[] = $day;

                continue;
            }

            if (self::changed($row, $day)) {
                $this->connection->update(
                    'rating_day',
                    self::values($day),
                    ['id' => $row['id']],
                    [
                        'reset' => 'boolean',
                    ],
                );
            }
        }

        $this->delete(array_values(array_map(static fn(array $row): string => $row['id'], $existing)));
        $this->insert($inserts);
    }

    /**
     * @param list<string> $seasons
     *
     * @return array<string, array{id: string, season_id: string, games: int, wins: int, rating_before: int, rating: int, reset: bool}> by player|day
     */
    private function existing(array $seasons): array
    {
        $existing = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT id, player_id, season_id, day, games, wins, rating_before, rating, reset FROM rating_day WHERE season_id IN (?)',
            [$seasons],
            [ArrayParameterType::STRING],
        ) as $row) {
            $existing[(string) $row['player_id'] . '|' . (string) $row['day']] = [
                'id' => (string) $row['id'],
                'season_id' => (string) $row['season_id'],
                'games' => (int) $row['games'],
                'wins' => (int) $row['wins'],
                'rating_before' => (int) $row['rating_before'],
                'rating' => (int) $row['rating'],
                'reset' => true === $row['reset'],
            ];
        }

        return $existing;
    }

    /**
     * @param array{id: string, season_id: string, games: int, wins: int, rating_before: int, rating: int, reset: bool} $row
     */
    private static function changed(array $row, RatingDayResult $day): bool
    {
        return (
            [$row['season_id'], $row['games'], $row['wins'], $row['rating_before'], $row['rating'], $row['reset']] !== [
                $day->season,
                $day->games,
                $day->wins,
                $day->ratingBefore,
                $day->rating,
                $day->reset,
            ]
        );
    }

    /**
     * @param list<string> $ids
     */
    private function delete(array $ids): void
    {
        foreach (array_chunk($ids, self::BATCH) as $chunk) {
            $this->connection->executeStatement(
                'DELETE FROM rating_day WHERE id IN (?)',
                [$chunk],
                [
                    ArrayParameterType::STRING,
                ],
            );
        }
    }

    /**
     * Multi-row inserts (the first recalculation writes thousands of rows).
     *
     * @param list<RatingDayResult> $days
     */
    private function insert(array $days): void
    {
        foreach (array_chunk($days, self::BATCH) as $chunk) {
            $parameters = [];

            foreach ($chunk as $day) {
                array_push($parameters, Uuid::v7()->toRfc4122(), ...array_values(self::values($day)));
            }

            $this->connection->executeStatement(
                'INSERT INTO rating_day (id, player_id, season_id, day, games, wins, rating_before, rating, reset) VALUES '
                    . implode(', ', array_fill(0, count($chunk), value: '(?, ?, ?, ?, ?, ?, ?, ?, ?)')),
                array_map(self::sqlValue(...), $parameters),
            );
        }
    }

    /**
     * @return array{player_id: string, season_id: string, day: string, games: int, wins: int, rating_before: int, rating: int, reset: bool}
     */
    private static function values(RatingDayResult $day): array
    {
        return [
            'player_id' => $day->player,
            'season_id' => $day->season,
            'day' => $day->day->format('Y-m-d'),
            'games' => $day->games,
            'wins' => $day->wins,
            'rating_before' => $day->ratingBefore,
            'rating' => $day->rating,
            'reset' => $day->reset,
        ];
    }

    private static function sqlValue(mixed $value): mixed
    {
        if (!is_bool($value)) {
            return $value;
        }

        return $value ? 'true' : 'false';
    }
}
