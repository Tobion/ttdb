<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Competition\CompetitionType;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use App\Query\StandingsQuery;
use App\Repository\TeamMatchRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * League pages: all group standings of a league, and a group with standings and schedule/results.
 */
final class LeagueController extends AbstractController
{
    public function __construct(
        private readonly StandingsQuery $standings,
        private readonly TeamMatchRepository $matches,
    ) {}

    #[Route('/league/{id}', name: 'app_league_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function league(#[MapEntity(id: 'id')] Competition $league): Response
    {
        if (CompetitionType::League !== $league->type) {
            throw $this->createNotFoundException('Not a league.');
        }

        $standings = [];

        foreach ($league->categories as $category) {
            foreach ($category->groups as $group) {
                $standings[$group->id->toRfc4122()] = $this->standings->forGroup($group);
            }
        }

        return $this->render('league/show.html.twig', ['league' => $league, 'standings' => $standings]);
    }

    #[Route('/group/{id}', name: 'app_group_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function group(#[MapEntity(id: 'id')] MatchGroup $group): Response
    {
        return $this->render('league/group.html.twig', [
            'group' => $group,
            'standings' => $this->standings->forGroup($group),
            'matches' => $this->matches->findByGroup($group),
        ]);
    }
}
