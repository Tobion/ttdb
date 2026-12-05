<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * Turns the decoded JSON answer into a {@see ScoresheetReading}. Defensive: the answer should match the
 * schema, but anything unexpected is dropped instead of trusted.
 */
final class ScoresheetReadingParser
{
    private const array POSITIONS = ['A', 'B', 'C', 'X', 'Y', 'Z'];

    /**
     * @param array<array-key, mixed> $data
     */
    public static function parse(array $data, string $model, int $inputTokens, int $outputTokens): ScoresheetReading
    {
        $doubles = AnswerValues::map($data['doubles'] ?? null);
        $sheet = AnswerValues::map($data['sheet'] ?? null);
        $totals = AnswerValues::map($data['totals'] ?? null);

        return new ScoresheetReading(
            self::lineup($data['lineup'] ?? null),
            ['home' => self::positions($doubles['home'] ?? null), 'away' => self::positions($doubles['away'] ?? null)],
            true === ($doubles['certain'] ?? null),
            self::games($data['games'] ?? null),
            [
                'homeTeam' => AnswerValues::string($sheet['home_team'] ?? null),
                'awayTeam' => AnswerValues::string($sheet['away_team'] ?? null),
                'category' => AnswerValues::string($sheet['category'] ?? null),
                'date' => AnswerValues::string($sheet['date'] ?? null),
            ],
            [
                'sets' => AnswerValues::string($totals['sets'] ?? null),
                'points' => AnswerValues::string($totals['points'] ?? null),
            ],
            AnswerValues::string($data['remarks'] ?? null),
            $model,
            $inputTokens,
            $outputTokens,
        );
    }

    /**
     * @return array<string, PlayerReading> the first entry per known position
     */
    private static function lineup(mixed $value): array
    {
        $lineup = [];

        foreach (AnswerValues::objects($value) as $entry) {
            $position = AnswerValues::string($entry['position'] ?? null);

            if (in_array($position, self::POSITIONS, strict: true) && !array_key_exists($position, $lineup)) {
                $lineup[$position] = PlayerReading::fromAnswer($entry);
            }
        }

        return $lineup;
    }

    /**
     * @return array<int, GameReading> the first entry per positive game number
     */
    private static function games(mixed $value): array
    {
        $games = [];

        foreach (AnswerValues::objects($value) as $entry) {
            $number = AnswerValues::positiveInt($entry['number'] ?? null);

            if (null !== $number && !array_key_exists($number, $games)) {
                $games[$number] = GameReading::fromAnswer($entry);
            }
        }

        return $games;
    }

    /**
     * @return list<string>
     */
    private static function positions(mixed $value): array
    {
        return array_values(array_unique(array_filter(
            AnswerValues::strings($value),
            static fn(string $position): bool => in_array($position, self::POSITIONS, strict: true),
        )));
    }
}
