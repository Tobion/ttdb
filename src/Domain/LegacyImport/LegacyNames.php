<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * Whether two names of a legacy number (licence, official) belong to the same person: the old app reused
 * numbers over the years. Spelling variants, a changed last name (marriage) or a changed first name and
 * swapped first and last names count as the same person; only if both differ it is another one.
 */
final class LegacyNames
{
    public static function samePerson(
        string $firstName,
        string $lastName,
        string $otherFirstName,
        string $otherLastName,
    ): bool {
        [$first, $last, $otherFirst, $otherLast] = array_map(self::normalize(...), [
            $firstName,
            $lastName,
            $otherFirstName,
            $otherLastName,
        ]);

        return $first === $otherFirst || $last === $otherLast || $first === $otherLast && $last === $otherFirst;
    }

    private static function normalize(string $name): string
    {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $name);

        $letters =
            preg_replace('/[^a-z]/', replacement: '', subject: false === $ascii ? mb_strtolower($name) : $ascii) ?? '';

        // "Müller", "Mueller" and "Muller" alike (only for comparing).
        return str_replace(['ae', 'oe', 'ue'], ['a', 'o', 'u'], $letters);
    }
}
