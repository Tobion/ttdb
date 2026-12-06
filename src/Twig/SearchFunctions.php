<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

use function Symfony\Component\String\u;

/**
 * Highlighting of search matches (SPEC §4.2).
 */
final class SearchFunctions
{
    /**
     * Escapes the text and marks the words starting with a query word (case- and accent-insensitive,
     * like the search itself).
     *
     * @param list<string> $words
     */
    #[AsTwigFilter('search_highlight', isSafe: ['html'])]
    public static function highlight(string $text, array $words): string
    {
        $needles = array_map(self::normalize(...), $words);
        $parts = preg_split('/([\s\-]+)/u', $text, flags: PREG_SPLIT_DELIM_CAPTURE);
        $html = '';

        foreach (false === $parts ? [$text] : $parts as $part) {
            $escaped = htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, encoding: 'UTF-8');
            $normalized = self::normalize($part);
            $matches =
                '' !== trim($part)
                && array_any(
                    $needles,
                    static fn(string $needle): bool => '' !== $needle && str_starts_with($normalized, $needle),
                );
            $html .= $matches ? '<mark>' . $escaped . '</mark>' : $escaped;
        }

        return $html;
    }

    private static function normalize(string $text): string
    {
        return u($text)->ascii()->lower()->toString();
    }
}
