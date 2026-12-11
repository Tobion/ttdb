<?php

declare(strict_types=1);

namespace App\Query;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The details of a player's games for the career stats: all players, set scores, ratings at the start of the
 * day and the highest rating.
 */
final readonly class CareerGameDetails
{
    private const int CHUNK = 1000;

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @param list<string> $games
     *
     * @return array<string, array<string, list<CareerPerson|null>>> game id => side => players by slot
     */
    public function players(array $games): array
    {
        $result = [];

        foreach (array_chunk($games, self::CHUNK) as $chunk) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT gp.game_id, gp.side, gp.player_id, p.last_name, p.first_name
                FROM game_player gp
                LEFT JOIN player pl ON pl.id = gp.player_id
                LEFT JOIN person p ON p.id = pl.person_id
                WHERE gp.game_id IN (:games) ORDER BY gp.slot',
                ['games' => $chunk],
                ['games' => ArrayParameterType::STRING],
            ) as $row) {
                $result[(string) $row['game_id']][(string) $row['side']][] = null === $row['player_id']
                    ? null
                    : new CareerPerson(
                        (string) $row['player_id'],
                        (string) $row['last_name'] . ', ' . (string) $row['first_name'],
                    );
            }
        }

        return $result;
    }

    /**
     * @param list<string> $games
     *
     * @return array<string, list<array{int, int}>> game id => set points (home, away)
     */
    public function sets(array $games): array
    {
        $result = [];

        foreach (array_chunk($games, self::CHUNK) as $chunk) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT game_id, home_points, away_points FROM game_set WHERE game_id IN (:games) ORDER BY number',
                ['games' => $chunk],
                ['games' => ArrayParameterType::STRING],
            ) as $row) {
                $result[(string) $row['game_id']][] = [(int) $row['home_points'], (int) $row['away_points']];
            }
        }

        return $result;
    }

    /**
     * The ratings at the start of each day of the player and their opponents.
     *
     * @param array<string, array<string, list<CareerPerson|null>>> $players
     *
     * @return array<string, array<string, int>> player id => day => rating before the day's games
     */
    public function ratings(string $player, array $players): array
    {
        $ids = [$player];

        foreach ($players as $sides) {
            foreach ($sides as $people) {
                foreach ($people as $person) {
                    if (null === $person) {
                        continue;
                    }

                    $ids[] = $person->id;
                }
            }
        }

        $result = [];

        foreach (array_chunk(array_values(array_unique($ids)), self::CHUNK) as $chunk) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT player_id, day, rating_before FROM rating_day WHERE player_id IN (:players)',
                ['players' => $chunk],
                ['players' => ArrayParameterType::STRING],
            ) as $row) {
                $result[(string) $row['player_id']][(string) $row['day']] = (int) $row['rating_before'];
            }
        }

        return $result;
    }

    /**
     * @return ?array{rating: int, day: \DateTimeImmutable}
     */
    public function highest(string $player): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT rating, day FROM rating_day WHERE player_id = ? ORDER BY rating DESC, day DESC LIMIT 1', [
            $player,
        ]);

        return (
            false === $row
                ? null
                : ['rating' => (int) $row['rating'], 'day' => new \DateTimeImmutable((string) $row['day'])]
        );
    }
}
