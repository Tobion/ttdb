<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\Player;
use App\Query\PlayerCareerQuery;
use App\Query\PlayerRatingQuery;
use App\Query\PlayerSeasonQuery;
use App\Repository\TeamMatchRepository;
use App\Repository\TeamRepository;
use App\Repository\TournamentGroupRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * A player's career across all seasons (SPEC §2.5): Elo history graph with the corresponding classifications
 * and a row per season; above them the career stats, including the teams the player was captain of and the
 * match reports (team matches and tournament groups) they entered.
 */
final class PlayerCareerController extends AbstractController
{
    public function __construct(
        private readonly PlayerRatingQuery $ratings,
        private readonly PlayerSeasonQuery $seasons,
        private readonly PlayerCareerQuery $careerStats,
        private readonly TeamRepository $teams,
        private readonly TeamMatchRepository $matches,
        private readonly TournamentGroupRepository $groups,
    ) {}

    #[Route(
        '/player/{id}/career',
        name: 'app_player_career',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
    )]
    public function __invoke(#[MapEntity(id: 'id')] Player $player): Response
    {
        return $this->render('player/career.html.twig', [
            'player' => $player,
            'seasons' => $this->seasons->seasonsOf($player),
            'graph' => $this->ratings->graph($player),
            'career' => $this->ratings->seasons($player),
            'stats' => $this->careerStats->stats($player),
            'captainOf' => $this->teams->findCaptainedBy($player->person),
            // team match reports and tournament group results, each entered at once
            'reportsEntered' =>
                $this->matches->countEnteredBy($player->person) + $this->groups->countEnteredBy($player->person),
        ]);
    }
}
