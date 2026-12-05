<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Season;
use App\Repository\SeasonRepository;
use Twig\Attribute\AsTwigFunction;

/**
 * The current season for the navigation (links to its standings and schedule).
 */
final readonly class SeasonFunctions
{
    public function __construct(
        private SeasonRepository $seasons,
    ) {}

    #[AsTwigFunction('current_season')]
    public function currentSeason(): ?Season
    {
        return $this->seasons->findCurrent();
    }
}
