<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\GameResult;
use App\Domain\Match\Side;
use App\Domain\Scoresheet\ScoresheetReading;
use App\Entity\TeamMatch;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Plausibility checks of a scoresheet reading (SPEC §2.2.4): the written "Endresultat" against the
 * recognised games, the sheet's team names and date against the match.
 */
final class ScoresheetChecks
{
    /**
     * @param array<int, GameResult> $results valid games
     */
    public static function totals(ScoresheetReading $reading, array $results, int $games): ?TranslatableMessage
    {
        $writtenSets = self::pair($reading->totals['sets']);
        $writtenPoints = self::pair($reading->totals['points']);

        if (count($results) !== $games || null === $writtenSets && null === $writtenPoints) {
            return null;
        }

        $sets = [0, 0];
        $points = [0, 0];

        foreach ($results as $result) {
            $sets[0] += $result->homeSets;
            $sets[1] += $result->awaySets;
            $points[0] += (int) (Side::Home === $result->winner());
            $points[1] += (int) (Side::Away === $result->winner());
        }

        if (
            (null === $writtenSets || $writtenSets === $sets)
            && (null === $writtenPoints || $writtenPoints === $points)
        ) {
            return null;
        }

        return new TranslatableMessage('scoresheet.warning.totals', [
            '%written%' => trim($reading->totals['sets'] . ' / ' . $reading->totals['points'], characters: ' /'),
            '%computed%' => sprintf('%d:%d / %d:%d', $sets[0], $sets[1], $points[0], $points[1]),
        ]);
    }

    /**
     * @return list<TranslatableMessage>
     */
    public static function header(TeamMatch $match, ScoresheetReading $reading): array
    {
        $warnings = [];
        $teams = [
            [$reading->sheet['homeTeam'], $match->homeTeam?->name],
            [$reading->sheet['awayTeam'], $match->awayTeam?->name],
        ];

        foreach ($teams as [$written, $expected]) {
            if (!('' !== $written && null !== $expected && !self::sameTeam($written, $expected))) {
                continue;
            }

            $warnings[] = new TranslatableMessage('scoresheet.warning.team', [
                '%written%' => $written,
                '%expected%' => $expected,
            ]);
        }

        $date = self::date($reading->sheet['date']);

        if (
            null !== $date
            && null !== $match->scheduledAt
            && $date->format('Y-m-d') !== $match->scheduledAt->format('Y-m-d')
        ) {
            $warnings[] = new TranslatableMessage('scoresheet.warning.date', [
                '%written%' => $date->format('d.m.Y'),
                '%expected%' => $match->scheduledAt->format('d.m.Y'),
            ]);
        }

        return $warnings;
    }

    /**
     * Handwritten team names vary ("Swisslife 2", "Swiss Life 2"): compare without spaces and
     * punctuation, and accept a close match.
     */
    private static function sameTeam(string $written, string $expected): bool
    {
        $normalize = static fn(string $name): string => (string) preg_replace(
            '/[^a-z0-9]/',
            replacement: '',
            subject: strtolower(strtr($name, [
                'ä' => 'a',
                'ö' => 'o',
                'ü' => 'u',
                'Ä' => 'a',
                'Ö' => 'o',
                'Ü' => 'u',
                'é' => 'e',
                'è' => 'e',
            ])),
        );
        $a = $normalize($written);
        $b = $normalize($expected);
        $length = strlen($a) + strlen($b);
        // Same measure as similar_text()'s percentage
        $percent = 0 === $length ? 100.0 : (200.0 * similar_text($a, $b)) / $length;

        return '' === $a || str_contains($a, $b) || str_contains($b, $a) || $percent >= 75.0;
    }

    private static function date(string $written): ?\DateTimeImmutable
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
     * @return array{int, int}|null
     */
    private static function pair(string $value): ?array
    {
        $parts = [];

        return (
            1 === preg_match('/^(\d{1,2})\s*[:\-]\s*(\d{1,2})$/', trim($value), $parts)
                ? [(int) $parts[1], (int) $parts[2]]
                : null
        );
    }
}
