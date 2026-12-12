<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Season;

/**
 * A club across all seasons (club history page): titles per competition and category, and per season its
 * league teams by number.
 */
final readonly class ClubHistory
{
    /**
     * @param list<array{season: Season, teams: array<int, list<ClubHistoryCell>>}> $seasons newest first; per team
     *     number one entry per league competition of the season (usually one)
     * @param list<array{competition: string, category: string, regional: bool, seasons: list<string>}> $titles
     *     competition "league" or "cup", most titles first
     */
    public function __construct(
        public array $seasons,
        public array $titles,
    ) {}

    /**
     * How often the club's teams moved up and down (the ▲/▼ of the table).
     *
     * @return array{up: int, down: int}
     */
    public function moves(): array
    {
        $up = 0;
        $down = 0;

        foreach ($this->seasons as $season) {
            foreach ($season['teams'] as $cells) {
                foreach ($cells as $cell) {
                    $up += 'up' === $cell->move ? 1 : 0;
                    $down += 'down' === $cell->move ? 1 : 0;
                }
            }
        }

        return ['up' => $up, 'down' => $down];
    }

    /**
     * @return list<int> the team numbers used in any season (the table's columns)
     */
    public function numbers(): array
    {
        $numbers = [];

        foreach ($this->seasons as $season) {
            array_push($numbers, ...array_keys($season['teams']));
        }

        $numbers = array_values(array_unique($numbers));
        sort($numbers);

        return $numbers;
    }

    /**
     * Promotion/relegation: the category of the same team number in the next season (the row above), compared
     * by level – the last entry of the season with the first one of the next.
     *
     * @param list<array{season: Season, teams: array<int, list<ClubHistoryCell>>}> $seasons newest first
     *
     * @return list<array{season: Season, teams: array<int, list<ClubHistoryCell>>}>
     */
    public static function withMoves(array $seasons): array
    {
        foreach ($seasons as $index => $season) {
            $next = $seasons[$index - 1]['teams'] ?? null;

            if (null === $next) {
                continue;
            }

            foreach ($season['teams'] as $number => $cells) {
                $last = count($cells) - 1;
                $then = $next[$number][0] ?? null;
                $move = match (true) {
                    null === $then, $then->level === $cells[$last]->level => null,
                    $then->level < $cells[$last]->level => 'up',
                    default => 'down',
                };
                $seasons[$index]['teams'][$number][$last] = $cells[$last]->withMove($move);
            }
        }

        return $seasons;
    }
}
