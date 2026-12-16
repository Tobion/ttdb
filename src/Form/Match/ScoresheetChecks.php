<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\GameResult;
use App\Domain\Match\Side;
use App\Domain\Scoresheet\AnswerValues;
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
        $writtenSets = AnswerValues::pair($reading->totals['sets']);
        $writtenPoints = AnswerValues::pair($reading->totals['points']);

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

        $date = self::date($reading->sheet['date'], $match->scheduledAt);

        return null === $date ? $warnings : [...$warnings, $date];
    }

    public static function date(string $written, ?\DateTimeImmutable $expected): ?TranslatableMessage
    {
        $date = AnswerValues::date($written);

        return (
            null === $date || null === $expected || $date->format('Y-m-d') === $expected->format('Y-m-d')
                ? null
                : new TranslatableMessage('scoresheet.warning.date', [
                    '%written%' => $date->format('d.m.Y'),
                    '%expected%' => $expected->format('d.m.Y'),
                ])
        );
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
}
