<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * What Claude read from a scoresheet photo – untrusted until mapped and validated
 * ({@see \App\Form\Match\ScoresheetPrefill}).
 */
final readonly class ScoresheetReading implements SheetReading
{
    /**
     * @param array<string, PlayerReading> $lineup position => player
     * @param array{home: list<string>, away: list<string>} $doubles positions of the doubles players
     * @param array<int, GameReading> $games game number => game
     * @param array{homeTeam: string, awayTeam: string, category: string, date: string} $sheet header as written
     * @param array{sets: string, points: string} $totals "Endresultat" as written, e.g. "25:13", "7:3"
     */
    public function __construct(
        public array $lineup,
        public array $doubles,
        public bool $doublesCertain,
        public array $games,
        public array $sheet,
        public array $totals,
        public string $remarks,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
    ) {}
}
