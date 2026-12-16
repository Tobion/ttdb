<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

use App\Domain\Match\Side;

/**
 * What Claude read from the photo of a tournament group's sheet – untrusted until mapped and validated
 * ({@see \App\Form\Tournament\GroupScoresheetPrefill}).
 */
final readonly class GroupSheetReading implements SheetReading
{
    /**
     * @param array<int, GameReading> $games by row of the sheet (from 1); player A is the home side. Rows with
     *                                       nothing written are missing.
     * @param array<int, ?Side> $winners written winner by row; null: it could not be identified. Rows without a
     *                                   written winner are missing.
     * @param array<int, array{wins: string, sets: string}> $totals written totals by player position, e.g. "3", "9:4"
     * @param array{category: string, round: string, group: string, date: string} $sheet header as written
     */
    public function __construct(
        public array $games,
        public array $winners,
        public array $totals,
        public array $sheet,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
    ) {}
}
