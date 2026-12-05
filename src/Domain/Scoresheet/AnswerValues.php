<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * Narrows values of the decoded JSON answer: anything of an unexpected type becomes empty.
 */
final class AnswerValues
{
    public static function string(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * @return list<array<array-key, mixed>> the objects of a list
     */
    public static function objects(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    /**
     * @return list<string> the non-empty strings of a list
     */
    public static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter(array_map(self::string(...), $value))) : [];
    }

    public static function positiveInt(mixed $value): ?int
    {
        return is_int($value) && $value >= 1 ? $value : null;
    }
}
