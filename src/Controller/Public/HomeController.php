<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Content\ContentKey;
use App\Entity\Season;
use App\Repository\CompetitionRepository;
use App\Repository\ContentBlockRepository;
use App\Repository\SeasonRepository;
use App\Repository\TeamMatchRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Home page: the TK's start page text, links into the current season (league, cup, schedule), latest results, played matches still awaiting their result and upcoming matches across the current seasons (news follow in M11).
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
        $current = $this->seasons->findAllCurrent();
        $now = $this->clock->now();

        return $this->render('home/index.html.twig', [
            'text' => $this->contentBlocks->findOneBy(['key' => ContentKey::Home])?->body,
            // The current season of every region (SPEC §2.9), each with its competitions.
            'current_seasons' => array_map(fn(Season $season): array => [
                'season' => $season,
                'competitions' => $this->competitions->findBySeason($season),
            ], $current),
            // One list each across the current seasons of all regions.
            'latest_results' => $this->matches->findLatestResults($current, self::LIST_LENGTH),
            'awaiting_result' => $this->matches->findAwaitingResult($current, $now),
            'upcoming' => $this->matches->findUpcoming($current, $now, self::LIST_LENGTH),
            // Without a current season: the seasons there are (newest first).
            'seasons' => [] === $current ? $this->seasons->findAllNewestFirst() : [],
        ]);
    }
}
