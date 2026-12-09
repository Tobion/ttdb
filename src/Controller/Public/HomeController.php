<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Content\ContentKey;
use App\Repository\CompetitionRepository;
use App\Repository\ContentBlockRepository;
use App\Repository\SeasonRepository;
use App\Repository\TeamMatchRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Home page: the TK's start page text, links into the current season (league, cup, schedule), latest results and upcoming matches of the current season (news follow in M11).
 */
final class HomeController extends AbstractController
{
    private const int LIST_LENGTH = 10;

    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly TeamMatchRepository $matches,
        private readonly CompetitionRepository $competitions,
        private readonly ContentBlockRepository $contentBlocks,
        private readonly ClockInterface $clock,
    ) {}

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(): Response
    {
        $season = $this->seasons->findCurrent();

        return $this->render('home/index.html.twig', [
            'text' => $this->contentBlocks->findOneBy(['key' => ContentKey::Home])?->body,
            'season' => $season,
            // Without a current season: the seasons there are (newest first).
            'seasons' => null === $season ? $this->seasons->findAllNewestFirst() : [],
            'competitions' => null === $season ? [] : $this->competitions->findBySeason($season),
            'latest_results' => null === $season ? [] : $this->matches->findLatestResults($season, self::LIST_LENGTH),
            'upcoming' => null === $season
                ? []
                : $this->matches->findUpcoming($season, $this->clock->now(), self::LIST_LENGTH),
        ]);
    }
}
