<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

/**
 * What the reader knows about the tournament group the photo belongs to.
 */
final readonly class GroupSheetContext
{
    /**
     * @param array<int, string> $players names by position (from 1)
     * @param list<array{int, int}> $games positions of player A and player B in the order of the sheet
     */
    public function __construct(
        public string $category,
        public string $round,
        public string $group,
        public ?\DateTimeImmutable $date,
        public array $players,
        public array $games,
    ) {}
}
