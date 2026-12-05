<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\Season;
use App\Query\PlayerUsageQuery;
use App\Repository\TeamMatchRepository;
use App\Repository\TeamRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * League team page: schedule/results and player usage (cup teams have no page, SPEC §4.1).
 */
final class TeamController extends AbstractController
{
    public function __construct(
        private readonly TeamRepository $teams,
        private readonly TeamMatchRepository $matches,
        private readonly PlayerUsageQuery $usage,
    ) {}

    #[Route('/season/{season}/team/{slug}', name: 'app_team_show', methods: ['GET'])]
    public function __invoke(#[MapEntity(mapping: ['season' => 'slug'])] Season $season, string $slug): Response
    {
        $team = $this->teams->findLeagueTeam($season, $slug) ?? throw $this->createNotFoundException(sprintf(
            'No league team "%s" in season %s.',
            $slug,
            $season->name,
        ));

        return $this->render('team/show.html.twig', [
            'team' => $team,
            'matches' => $this->matches->findByTeam($team),
            'usage' => $this->usage->forTeam($team),
        ]);
    }
}
