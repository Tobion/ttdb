<?php

declare(strict_types=1);

namespace App\Query;

/**
 * A league team of a club in a season (club history): category, final rank, and whether it moved up or
 * down to the next season (compared with the team of the same number then).
 */
final readonly class ClubHistoryCell
{
    public function __construct(
        public string $team,
        public ?string $group,
        /** "A", "B", … (the category name without "Kategorie") */
        public string $category,
        /** the category's level by its letter: 1 = A (highest) */
        public int $level,
        /** null before the team has played */
        public ?int $rank,
        public bool $withdrawn,
        /** 'up', 'down' or null */
        public ?string $move = null,
    ) {}

    public function withMove(?string $move): self
    {
        return new self($this->team, $this->group, $this->category, $this->level, $this->rank, $this->withdrawn, $move);
    }
}
