<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Match\MatchFormat;
use App\Entity\TeamMatch;

/**
 * The result of a legacy team match (league or cup): rebuilt from the stored games, checked against the
 * stored totals and recorded on the match; skipped (match left without result) if it can't be rebuilt.
 */
final class ResultImport
{
    public static function record(
        SeasonImport $import,
        TeamMatch $match,
        MatchFormat $format,
        int $event,
        LegacyTotals $totals,
    ): void {
        try {
            $reconstructed = LineupReconstructor::reconstruct($format, $import->games($event), $totals);
            LegacyMatchRecorder::record($match, $reconstructed, $import->players);
        } catch (LegacyDataProblem $problem) {
            $import->report->note(sprintf('Match %d: no result imported – %s', $event, $problem->getMessage()));

            return;
        }

        // Entered on the match day, not on the day of the import.
        $match->markEntered(null, $match->scheduledAt ?? $import->season->startsOn);
        $import->report->count('results');

        if ([] !== $reconstructed->inferred) {
            $import->report->note(sprintf(
                'Match %d: game %s not stored, inferred from the totals.',
                $event,
                implode(', ', $reconstructed->inferred),
            ));
        }

        if ([] !== $reconstructed->repeated) {
            $import->report->note(sprintf(
                'Match %d: game %s not stored (a single stored twice instead): the repeated scores taken in game order.',
                $event,
                implode(', ', $reconstructed->repeated),
            ));
        }

        if ([] !== $reconstructed->missing) {
            $import->report->count('results with games not played');
        }

        if ([$match->homeGames, $match->awayGames] !== [$totals->homeGames, $totals->awayGames]) {
            $import->report->note(sprintf(
                'Match %d: %d:%d computed, %d:%d stored.',
                $event,
                $match->homeGames ?? 0,
                $match->awayGames ?? 0,
                $totals->homeGames,
                $totals->awayGames,
            ));
        }
    }
}
