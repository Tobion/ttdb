<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\Player;
use App\Query\PlayerRatingQuery;
use App\Query\PlayerSeasonQuery;
use App\Repository\SeasonRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Player page (SPEC §2.5): record, teams and games of a season (`?season=2026-27`; default: the current
 * season if the player has data in it, otherwise a redirect to their career page).
 */
final class PlayerController extends AbstractController
{
    public function __construct(
        private readonly PlayerSeasonQuery $query,
        private readonly SeasonRepository $seasonRepository,
        private readonly PlayerRatingQuery $ratings,
    ) {}

    #[Route('/player/{id}', name: 'app_player_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function __invoke(
        #[MapEntity(id: 'id')]
        Player $player,
        #[MapQueryParameter]
        ?string $season = null,
    ): Response {
        $seasons = $this->query->seasonsOf($player);

        if (null === $season) {
            // Active in the current season: that season; otherwise the career across all seasons.
            $current = $this->seasonRepository->findCurrent();

            if (null === $current || !in_array($current, $seasons, strict: true)) {
                return $this->redirectToRoute('app_player_career', ['id' => $player->id]);
            }
        }

        $selected = null === $season
            ? $this->seasonRepository->findCurrent()
            : $this->seasonRepository->findOneBySlug($season);

        if (null === $selected) {
            throw $this->createNotFoundException('No such season.');
        }

        return $this->render('player/show.html.twig', [
            'stats' => $this->query->forSeason($player, $selected, $seasons),
            'rating' => $this->ratings->inSeason($player, $selected),
        ]);
    }
}
