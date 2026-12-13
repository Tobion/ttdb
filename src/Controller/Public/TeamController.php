<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Query\PlayerUsageQuery;
use App\Repository\TeamMatchRepository;
use App\Repository\TeamRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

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

    #[Route('/team/{id}', name: 'app_team_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function __invoke(string $id): Response
    {
        $team = $this->teams->findLeagueTeam($id) ?? throw $this->createNotFoundException('No such league team.');

        return $this->render('team/show.html.twig', [
            'team' => $team,
            'matches' => $this->matches->findByTeam($team),
            'usage' => $this->usage->forTeam($team),
        ]);
    }
}
