<?php

declare(strict_types=1);

namespace App\Twig;

use App\Domain\Competition\CompetitionType;
use App\Domain\Season\ViewedSeason;
use App\Entity\Competition;
use App\Entity\Region;
use App\Entity\Season;
use App\Repository\CompetitionRepository;
use App\Repository\RegionRepository;
use App\Repository\SeasonRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * The seasons for the navigation and the season switcher: the navigation shows the competitions of the season
 * the page belongs to ({@see ViewedSeason}), else of the current season if there is only one (SPEC §2.9: one per
 * region).
 */
final class SeasonFunctions implements ResetInterface
{
    /** @var ?array<string, Competition> type => competition of the navigation's season, loaded once per request */
    private ?array $current = null;

    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly RegionRepository $regions,
        private readonly CompetitionRepository $competitions,
        private readonly UrlGeneratorInterface $urls,
        private readonly ViewedSeason $viewed,
    ) {}

    public function reset(): void
    {
        $this->current = null;
    }

    /**
     * The current season of the region; without a region the only current season (null with several).
     */
    #[AsTwigFunction('current_season')]
    public function currentSeason(?Region $region = null): ?Season
    {
        return null === $region ? $this->seasons->findSoleCurrent() : $this->seasons->findCurrentOf($region);
    }

    /**
     * "2027/28", with several regions "ZH 2027/28" (SPEC §2.9).
     */
    #[AsTwigFilter('season_name')]
    public function seasonName(Season $season): string
    {
        return $this->regions->hasSeveral() ? $season->label : $season->name;
    }

    /**
     * The season of the page (a competition, group, team, match, … of it), null on pages without a season.
     */
    private function viewedSeason(): ?Season
    {
        // The list (needed by the navigation anyway) loads the page's season too: no query for it alone.
        $this->seasons->findAllNewestFirst();

        return $this->viewed->get();
    }

    /**
     * The season the navigation shows: the page's, else the only current one.
     */
    #[AsTwigFunction('nav_season')]
    public function navSeason(): ?Season
    {
        if (null !== $this->viewed->competition()) {
            // Loads the page's competition with its season's competitions (one query for the navigation).
            $this->currentCompetition(CompetitionType::League);
        }

        return $this->viewedSeason() ?? $this->seasons->findSoleCurrent();
    }

    /**
     * The region menus of the navigation – only with several current seasons: a single season's competitions are in
     * the navigation itself. Each region has its current season; the page's region has the page's season.
     *
     * @return list<array{season: Season, viewed: bool, competitions: list<Competition>}> by region name
     */
    #[AsTwigFunction('nav_regions')]
    public function navRegions(): array
    {
        $current = $this->seasons->findAllCurrent();

        if (count($current) < 2) {
            return [];
        }

        $page = $this->viewed->competition();
        // A season page names its season; a competition's is known once the query below has loaded it.
        $pageSeason = null === $page ? $this->viewed->get() : null;
        $competitions = $this->competitions->findBySeasons(
            null === $pageSeason ? $current : [...$current, $pageSeason],
            $page,
        );
        $pageSeason ??= $this->viewed->get();

        return array_map(static function (Season $season) use ($pageSeason, $competitions): array {
            $viewed = $pageSeason?->region === $season->region;
            $shown = $viewed ? $pageSeason : $season;

            return [
                'season' => $shown,
                'viewed' => $viewed,
                'competitions' => array_values(array_filter(
                    $competitions,
                    static fn(Competition $competition): bool => $competition->season === $shown,
                )),
            ];
        }, $current);
    }

    /**
     * The region whose clubs "Vereine" in the navigation lists: of the only current season; without a current season
     * the only region. Null with several – then each region's menu has its clubs ({@see navRegions()}).
     */
    #[AsTwigFunction('nav_clubs_region')]
    public function navClubsRegion(): ?Region
    {
        $current = $this->seasons->findAllCurrent();

        if ([] !== $current) {
            return 1 === count($current) ? $current[0]->region : null;
        }

        $regions = $this->regions->findAllOrdered();

        return 1 === count($regions) ? $regions[0] : null;
    }

    /**
     * Whether the page is the region's page or one of its clubs' ("Vereine" in the navigation).
     */
    #[AsTwigFunction('views_clubs_of')]
    public function viewsClubsOf(Region $region): bool
    {
        return $this->viewed->region() === $region;
    }

    /**
     * The competition of the page, null on pages without one.
     */
    #[AsTwigFunction('viewed_competition')]
    public function viewedCompetition(): ?Competition
    {
        return $this->viewed->competition();
    }

    /**
     * The seasons of a region (season switcher), without a region all seasons, newest first – loaded once per
     * request, together with the current seasons.
     *
     * @return list<Season>
     */
    #[AsTwigFunction('seasons')]
    public function seasons(?Region $region = null): array
    {
        return null === $region ? $this->seasons->findAllNewestFirst() : $this->seasons->findOfRegion($region);
    }

    /**
     * The league of the navigation's season ("Meisterschaft" in the navigation shows its standings).
     */
    #[AsTwigFunction('current_league')]
    public function currentLeague(): ?Competition
    {
        return $this->currentCompetition(CompetitionType::League);
    }

    /**
     * The cup of the navigation's season ("Cup" in the navigation, once it exists).
     */
    #[AsTwigFunction('current_cup')]
    public function currentCup(): ?Competition
    {
        return $this->currentCompetition(CompetitionType::Cup);
    }

    /**
     * The tournament of the navigation's season ("RLT" in the navigation, once it exists).
     */
    #[AsTwigFunction('current_tournament')]
    public function currentTournament(): ?Competition
    {
        return $this->currentCompetition(CompetitionType::Tournament);
    }

    /**
     * The public page of a competition: league standings, cup bracket or tournament overview.
     */
    #[AsTwigFunction('competition_path')]
    public function competitionPath(Competition $competition): string
    {
        return $this->urls->generate(match ($competition->type) {
            CompetitionType::League => 'app_league_show',
            CompetitionType::Cup => 'app_cup_show',
            CompetitionType::Tournament => 'app_tournament_show',
        }, ['id' => $competition->id->toRfc4122()]);
    }

    private function currentCompetition(CompetitionType $type): ?Competition
    {
        if (null === $this->current) {
            // The season list first: it loads the page's season along with the others.
            $this->seasons->findAllNewestFirst();
            $pageCompetition = $this->viewed->competition();
            $season = null === $pageCompetition ? $this->navSeason() : null;
            $this->current = [];

            $competitions = match (true) {
                null !== $pageCompetition => $this->competitions->findBySeasonOf($pageCompetition),
                null !== $season => $this->competitions->findBy(['season' => $season]),
                default => [],
            };

            foreach ($competitions as $competition) {
                $this->current[$competition->type->value] ??= $competition;
            }
        }

        return $this->current[$type->value] ?? null;
    }
}
