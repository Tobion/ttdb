<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

use App\Domain\Match\Side;

/**
 * Turns the decoded JSON answer into a {@see GroupSheetReading}; anything unexpected is dropped
 * ({@see ScoresheetReadingParser}).
 */
final class GroupSheetReadingParser
{
    /**
     * @param array<array-key, mixed> $data
     */
    public static function parse(array $data, string $model, int $inputTokens, int $outputTokens): GroupSheetReading
    {
        $games = [];
        $winners = [];

        foreach (AnswerValues::objects($data['games'] ?? null) as $entry) {
            $row = AnswerValues::positiveInt($entry['row'] ?? null);

            if (null === $row || array_key_exists($row, $games)) {
                continue;
            }

            $games[$row] = GameReading::fromAnswer($entry);
            $winner = match ($entry['winner'] ?? null) {
                GroupSheetPrompt::WINNER_A => Side::Home,
                GroupSheetPrompt::WINNER_B => Side::Away,
                default => null,
            };

            if (null !== $winner) {
                $winners[$row] = $winner;
            }
        }

        $totals = [];

        foreach (AnswerValues::objects($data['players'] ?? null) as $entry) {
            $position = AnswerValues::positiveInt($entry['position'] ?? null);

            if (null !== $position) {
                $totals[$position] ??= [
                    'wins' => AnswerValues::string($entry['wins'] ?? null),
                    'sets' => AnswerValues::string($entry['sets'] ?? null),
                ];
            }
        }

        $sheet = AnswerValues::map($data['sheet'] ?? null);

        return new GroupSheetReading(
            $games,
            $winners,
            $totals,
            [
                'category' => AnswerValues::string($sheet['category'] ?? null),
                'round' => AnswerValues::string($sheet['round'] ?? null),
                'group' => AnswerValues::string($sheet['group'] ?? null),
                'date' => AnswerValues::string($sheet['date'] ?? null),
            ],
            $model,
            $inputTokens,
            $outputTokens,
        );
    }
}
