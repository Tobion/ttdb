<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Competition;

/**
 * A player's record in one competition of a season (walkovers and annulled games excluded); "matches" are
 * team matches, or tournament groups (rounds) played.
 */
final class CompetitionRecord
{
    public private(set) int $singlesWon = 0;
    public private(set) int $singlesLost = 0;
    public private(set) int $doublesWon = 0;
    public private(set) int $doublesLost = 0;

    /** @var array<string, true> team match or tournament group id => true */
    private array $matchIds = [];

    public function __construct(
        public readonly Competition $competition,
    ) {}

    public int $matches {
        get => count($this->matchIds);
    }

    public function add(PlayerGameRow $row): void
    {
        $this->matchIds[$row->occasion()->id->toRfc4122()] = true;

        if (!$row->counts()) {
            return;
        }

        match (true) {
            $row->doubles && $row->won => ++$this->doublesWon,
            $row->doubles => ++$this->doublesLost,
            $row->won => ++$this->singlesWon,
            default => ++$this->singlesLost,
        };
    }

    /**
     * @return int|null percentage of singles won, null without singles
     */
    public function singlesWinRate(): ?int
    {
        $total = $this->singlesWon + $this->singlesLost;

        return 0 === $total ? null : (int) round((100 * $this->singlesWon) / $total);
    }
}
