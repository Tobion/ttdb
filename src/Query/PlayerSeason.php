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
     * @param list<array{team: Team, regular: bool, matches: int}> $teams
     * @param list<PlayerGameRow> $games newest first
     */
    public function __construct(
        public Player $player,
        public Season $season,
        public array $seasons,
        public ?PlayerRegistration $registration,
        public ?Classification $classification,
        public array $teams,
        public array $games,
    ) {}

    /**
     * The record over the whole season (all competitions).
     */
    public function total(): SeasonRecord
    {
        return new SeasonRecord($this->games);
    }

    /**
     * The games per league group (cup: per category, tournament: per group of a round), league first, then
     * cup and tournament; singles and doubles apart.
     *
     * @return list<PlayerGameSection>
     */
    public function sections(): array
    {
        $sections = [];

        foreach ($this->games as $row) {
            $match = $row->game->match;

            if (null === $match) {
                $group = $row->tournamentGroup();
                $competition = $group->round->competition;
                $key = implode('/', [
                    $competition->type->order(),
                    $competition->id->toRfc4122(),
                    // Newest round first
                    sprintf('%03d', 999 - $group->round->number),
                    $group->category->sort,
                    $group->name,
                ]);
                $sections[$key] ??= new PlayerGameSection($competition, $group->category, null, $group);
                $sections[$key]->add($row);

                continue;
            }

            $category = $match->group->category ?? $row->ownTeam?->category;
            $key = implode('/', [
                $match->competition->type->order(),
                $match->competition->id->toRfc4122(),
                $category->sort ?? 0,
                $match->group->name ?? $category->name ?? '',
            ]);
            $sections[$key] ??= new PlayerGameSection($match->competition, $category, $match->group);
            $sections[$key]->add($row);
        }

        ksort($sections, SORT_NATURAL);

        return array_values($sections);
    }
}
