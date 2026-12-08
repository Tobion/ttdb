<?php

declare(strict_types=1);

namespace App\Twig;

use App\Domain\Competition\CompetitionType;
use App\Entity\Competition;
use App\Entity\Season;
use App\Repository\CompetitionRepository;
use App\Repository\SeasonRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * The current season with its league and cup for the navigation.
 */
final class SeasonFunctions implements ResetInterface
{
    /** @var ?array<string, Competition> type => competition of the current season, loaded once per request */
    private ?array $current = null;

    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly CompetitionRepository $competitions,
        private readonly UrlGeneratorInterface $urls,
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

    /**
     * The tournament of the current season ("RLT" in the navigation, once it exists).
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
            $season = $this->seasons->findCurrent();
            $this->current = [];

            foreach (null === $season ? [] : $this->competitions->findBy(['season' => $season]) as $competition) {
                $this->current[$competition->type->value] ??= $competition;
            }
        }

        return $this->current[$type->value] ?? null;
    }
}
