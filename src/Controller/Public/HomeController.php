<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Content\ContentKey;
use App\Domain\Schedule\CurrentMatches;
use App\Entity\Season;
use App\Repository\CompetitionRepository;
use App\Repository\ContentBlockRepository;
use App\Repository\SeasonRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Home page: the TK's start page text, links into the current season (league, cup, schedule), matches and tournament groups of the last and next 7 days and those still awaiting their result, across the current seasons (news follow in M11).
 */
final class HomeController extends AbstractController
{
    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly CurrentMatches $currentMatches,
        private readonly CompetitionRepository $competitions,
        private readonly ContentBlockRepository $contentBlocks,
    ) {}

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(): Response
    {
        $current = $this->seasons->findAllCurrent();

        return $this->render('home/index.html.twig', [
            'text' => $this->contentBlocks->findOneBy(['key' => ContentKey::Home])?->body,
            // The current season of every region (SPEC §2.9), each with its competitions.
            'current_seasons' => array_map(fn(Season $season): array => [
                'season' => $season,
                'competitions' => $this->competitions->findBySeason($season),
            ], $current),
            // One list each across the current seasons of all regions.
            'matches' => $this->currentMatches->of($current),
            // Without a current season: the seasons there are (newest first).
            'seasons' => [] === $current ? $this->seasons->findAllNewestFirst() : [],
        ]);
    }
}
