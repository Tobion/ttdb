<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\MatchScheduleChange;
use App\Entity\TeamMatch;

/**
 * Everything the match report page shows (see {@see MatchReportQuery}).
 */
final readonly class MatchReportView
{
    /**
     * @param array<string, list<array{position: string, player: ?\App\Entity\Player, classification: ?int}>> $lineups side => rows
     * @param array<string, list<array{player: ?\App\Entity\Player, classification: ?int}>> $doubles side => players
     * @param list<array{game: \App\Entity\Game, home: list<?\App\Entity\Player>, away: list<?\App\Entity\Player>, sets: list<string>, walkover: ?\App\Domain\Match\Side}> $games
     * @param array{balls: ?array{int, int}, sets: array{int, int}, games: array{int, int}}|null $totals
     * @param list<MatchScheduleChange> $scheduleChanges
     */
    public function __construct(
        public TeamMatch $match,
        public array $lineups,
        public array $doubles,
        public array $games,
        public ?array $totals,
        public array $scheduleChanges,
    ) {}
}
