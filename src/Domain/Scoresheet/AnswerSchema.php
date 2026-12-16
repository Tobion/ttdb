<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * Building blocks of the JSON schemas for Claude's answers (structured output).
 */
final class AnswerSchema
{
    /**
     * Structured output: every property required, no additional properties.
     *
     * @param array<string, array<string, mixed>> $properties
     *
     * @return array<string, mixed>
     */
    public static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }

    /**
     * The result of a game ({@see GameReading::fromAnswer()}).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function gameResult(): array
    {
        return [
            'sets' => ['type' => 'array', 'items' => ['type' => 'string']],
            'set_score' => ['type' => 'string'],
            'outcome' => [
                'type' => 'string',
                'enum' => [
                    GameReading::PLAYED,
                    GameReading::WALKOVER_HOME,
                    GameReading::WALKOVER_AWAY,
                    GameReading::NOT_PLAYED,
                ],
            ],
            'certain' => ['type' => 'boolean'],
        ];
    }
}
