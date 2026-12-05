<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * Compares a reading field by field with the expected result of an evaluation case
 * ({@see ScoresheetEvaluation}).
 */
final readonly class ScoresheetComparison
{
    /**
     * @param array<string, string> $playerNames roster id => name
     */
    public function __construct(
        private array $playerNames,
    ) {}

    /**
     * @param array<array-key, mixed> $expected the "expected" part of a case file
     *
     * @return list<array{type: string, field: string, expected: string, actual: string}>
     */
    public function compare(array $expected, ScoresheetReading $reading): array
    {
        $results = [];
        $lineup = AnswerValues::map($expected['lineup'] ?? null);

        foreach (array_keys($lineup) as $position) {
            $results[] = self::result(
                'player',
                (string) $position,
                AnswerValues::string($lineup[$position]),
                $this->player($reading->lineup[(string) $position] ?? null),
            );
        }

        $doubles = AnswerValues::map($expected['doubles'] ?? null);

        foreach (['home', 'away'] as $side) {
            if (!array_key_exists($side, $doubles)) {
                continue;
            }

            $results[] = self::result(
                'doubles',
                $side,
                implode('+', AnswerValues::strings($doubles[$side])),
                implode('+', $reading->doubles[$side]),
            );
        }

        $games = AnswerValues::map($expected['games'] ?? null);

        foreach (array_keys($games) as $number) {
            $results[] = self::result(
                'game',
                (string) $number,
                AnswerValues::string($games[$number]),
                self::game($reading->games[(int) $number] ?? null),
            );
        }

        $totals = AnswerValues::map($expected['totals'] ?? null);

        foreach (['sets', 'points'] as $key) {
            if (!array_key_exists($key, $totals)) {
                continue;
            }

            $results[] = self::result('totals', $key, AnswerValues::string($totals[$key]), $reading->totals[$key]);
        }

        return $results;
    }

    private function player(?PlayerReading $reading): string
    {
        return match (true) {
            null === $reading => '–',
            PlayerReading::PLAYER === $reading->kind => $this->playerNames[(string) $reading->playerId] ?? 'invalid id',
            default => $reading->kind,
        };
    }

    private static function game(?GameReading $game): string
    {
        return match (true) {
            null === $game => '–',
            GameReading::PLAYED !== $game->outcome => $game->outcome,
            [] !== $game->sets => implode(' ', $game->sets),
            default => 'set ' . $game->setScore,
        };
    }

    /**
     * @return array{type: string, field: string, expected: string, actual: string}
     */
    private static function result(string $type, string $field, string $expected, string $actual): array
    {
        return ['type' => $type, 'field' => $field, 'expected' => trim($expected), 'actual' => trim($actual)];
    }
}
