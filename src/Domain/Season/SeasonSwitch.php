<?php

declare(strict_types=1);

namespace App\Domain\Season;

use App\Domain\Competition\CompetitionType;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\Season;
use App\Repository\CompetitionRepository;
use App\Repository\TeamRepository;

/**
 * Where the season switcher of a page leads in another season: the same kind of page there, else the
 * competition, else the season overview – so switching never ends on a missing page. Resolved only when the
 * switcher is used (the switcher links carry just the kind of page), so it costs no queries per page view.
 */
final readonly class SeasonSwitch
{
    /** Kinds of pages the switcher links from ("league" etc.: the competition of that type). */
    public const array TARGETS = ['season', 'schedule', 'league', 'cup', 'tournament'];

    public function __construct(
        private CompetitionRepository $competitions,
        private TeamRepository $teams,
    ) {}

    /**
     * @param string $target one of {@see TARGETS}
     * @param ?string $team id of a league team (team page): the same club's team with that number there
     * @param ?string $category name of a tournament category (category and group pages)
     *
     * @return array{string, array<string, string>} route name and parameters
     */
    public function target(Season $season, string $target, ?string $team = null, ?string $category = null): array
    {
        $type = CompetitionType::tryFrom($target);

        if ('schedule' === $target) {
            return ['app_season_schedule', ['season' => $season->slug]];
        }

        $competition = null === $type ? null : $this->competitionOf($season, $type);

        if (null === $competition) {
            return ['app_season_show', ['season' => $season->slug]];
        }

        $league = CompetitionType::League === $competition->type;

        $from = $league && null !== $team ? $this->teams->findLeagueTeam($team) : null;
        $same = null === $from ? null : $this->teams->findSameLeagueTeam($from, $season);

        if (null !== $same) {
            return ['app_team_show', ['id' => $same->id->toRfc4122()]];
        }

        $tournament = CompetitionType::Tournament === $competition->type;
        $sameCategory = $tournament && null !== $category ? $this->categoryNamed($competition, $category) : null;

        if (null !== $sameCategory) {
            return [
                'app_tournament_category',
                ['id' => $competition->id->toRfc4122(), 'category' => $sameCategory->id->toRfc4122()],
            ];
        }

        return [
            match ($competition->type) {
                CompetitionType::League => 'app_league_show',
                CompetitionType::Cup => 'app_cup_show',
                CompetitionType::Tournament => 'app_tournament_show',
            },
            ['id' => $competition->id->toRfc4122()],
        ];
    }

    private function competitionOf(Season $season, CompetitionType $type): ?Competition
    {
        foreach ($this->competitions->findBySeason($season) as $competition) {
            if ($type === $competition->type) {
                return $competition;
            }
        }

        return null;
    }

    private function categoryNamed(Competition $competition, string $name): ?Category
    {
        foreach ($competition->categories as $category) {
            if ($name === $category->name) {
                return $category;
            }
        }

        return null;
    }
}
