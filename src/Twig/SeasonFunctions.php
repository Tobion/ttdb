<?php

declare(strict_types=1);

namespace App\Twig;

use App\Domain\Competition\CompetitionType;
use App\Domain\Season\ViewedSeason;
use App\Entity\Competition;
use App\Entity\Season;
use App\Repository\CompetitionRepository;
use App\Repository\SeasonRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The seasons for the navigation and the season switcher: the navigation shows the competitions of the season
 * the page belongs to ({@see ViewedSeason}), else of the current season.
 */
final class SeasonFunctions implements ResetInterface
{
    /** @var ?array<string, Competition> type => competition of the navigation's season, loaded once per request */
    private ?array $current = null;

    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly CompetitionRepository $competitions,
        private readonly UrlGeneratorInterface $urls,
        private readonly ViewedSeason $viewed,
    ) {}

    public function reset(): void
    {
        $this->current = null;
    }

    #[AsTwigFunction('current_season')]
    public function currentSeason(): ?Season
    {
        return $this->seasons->findCurrent();
    }

    /**
     * The season of the page (a competition, group, team, match, … of it), null on pages without a season.
     */
    #[AsTwigFunction('viewed_season')]
    public function viewedSeason(): ?Season
    {
        // The list (needed by the navigation anyway) loads the page's season too: no query for it alone.
        $this->seasons->findAllNewestFirst();

        return $this->viewed->get();
    }

    /**
     * The season the navigation shows: the page's, else the current one.
     */
    #[AsTwigFunction('nav_season')]
    public function navSeason(): ?Season
    {
        if (null !== $this->viewed->competition()) {
            // Loads the page's competition with its season's competitions (one query for the navigation).
            $this->currentCompetition(CompetitionType::League);
        }

        return $this->viewedSeason() ?? $this->seasons->findCurrent();
    }

    /**
     * All seasons, newest first (season switcher) – loaded once per request, together with the current season.
     *
     * @return list<Season>
     */
    #[AsTwigFunction('seasons')]
    public function seasons(): array
    {
        return $this->seasons->findAllNewestFirst();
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
