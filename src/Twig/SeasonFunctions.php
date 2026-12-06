<?php

declare(strict_types=1);

namespace App\Twig;

use App\Domain\Competition\CompetitionType;
use App\Entity\Competition;
use App\Entity\Season;
use App\Repository\CompetitionRepository;
use App\Repository\SeasonRepository;
use Twig\Attribute\AsTwigFunction;

/**
 * The current season with its league and cup for the navigation.
 */
final readonly class SeasonFunctions
{
    public function __construct(
        private SeasonRepository $seasons,
        private CompetitionRepository $competitions,
    ) {}

    #[AsTwigFunction('current_season')]
    public function currentSeason(): ?Season
    {
        return $this->seasons->findCurrent();
    }

    /**
     * The league of the current season ("Tabellen" in the navigation shows its standings).
     */
    #[AsTwigFunction('current_league')]
    public function currentLeague(): ?Competition
    {
        return $this->currentCompetition(CompetitionType::League);
    }

    /**
     * The cup of the current season ("Cup" in the navigation, once it exists).
     */
    #[AsTwigFunction('current_cup')]
    public function currentCup(): ?Competition
    {
        return $this->currentCompetition(CompetitionType::Cup);
    }

    private function currentCompetition(CompetitionType $type): ?Competition
    {
        $season = $this->seasons->findCurrent();

        return null === $season ? null : $this->competitions->findOneBy(['season' => $season, 'type' => $type]);
    }
}
