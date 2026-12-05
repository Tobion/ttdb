<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Classification;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Entity\Team;

/**
 * Everything the player page shows for one season.
 */
final readonly class PlayerSeason
{
    /**
     * @param list<Season> $seasons seasons with data for the player (season selector), newest first
     * @param list<CompetitionRecord> $records
     * @param list<array{team: Team, regular: bool, matches: int}> $teams
     * @param list<PlayerGameRow> $games newest first
     */
    public function __construct(
        public Player $player,
        public Season $season,
        public array $seasons,
        public ?PlayerRegistration $registration,
        public ?Classification $classification,
        public array $records,
        public array $teams,
        public array $games,
    ) {}

    /**
     * The games grouped by match (newest match first).
     *
     * @return list<list<PlayerGameRow>>
     */
    public function gamesByMatch(): array
    {
        $groups = [];

        foreach ($this->games as $row) {
            $groups[$row->teamMatch()->id->toRfc4122()][] = $row;
        }

        return array_values($groups);
    }
}
