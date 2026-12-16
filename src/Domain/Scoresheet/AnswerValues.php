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

    /**
     * A handwritten date: "7.9.27", "07.09.2027".
     */
    public static function date(string $written): ?\DateTimeImmutable
    {
        $parts = [];

        if (1 !== preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{2}|\d{4})$/', trim($written), $parts)) {
            return null;
        }

        $year = strlen($parts[3]) === 2 ? 2000 + (int) $parts[3] : (int) $parts[3];

        return checkdate((int) $parts[2], (int) $parts[1], $year)
            ? new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $parts[2], $parts[1]))
            : null;
    }

    /**
     * @return array{int, int}|null "25:13"
     */
    public static function pair(string $written): ?array
    {
        $parts = [];

        return (
            1 === preg_match('/^(\d{1,2})\s*[:\-]\s*(\d{1,2})$/', trim($written), $parts)
                ? [(int) $parts[1], (int) $parts[2]]
                : null
        );
    }
}
