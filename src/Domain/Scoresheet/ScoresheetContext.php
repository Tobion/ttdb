<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

use App\Domain\Match\MatchFormat;

/**
 * What the reader knows about the match the photo belongs to (no entities: also used by the evaluation
 * command with made-up matches).
 */
final readonly class ScoresheetContext
{
    /**
     * @param list<RosterPlayer> $homePlayers registered players of the home club
     * @param list<RosterPlayer> $awayPlayers registered players of the away club
     */
    public function __construct(
        public MatchFormat $format,
        public string $homeTeam,
        public string $awayTeam,
        public ?string $category,
        public ?\DateTimeImmutable $date,
        public array $homePlayers,
        public array $awayPlayers,
    ) {}
}
