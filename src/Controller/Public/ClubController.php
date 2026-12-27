<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\Club;
use App\Query\ClubHistoryQuery;
use App\Query\ClubSeasonQuery;
use App\Query\TeamPlacementQuery;
use App\Repository\SeasonRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Club pages (not season-scoped) with contacts, venues and – per season (`?season=…`, default current) – teams
 * and players. The clubs are listed on their region's page ({@see RegionController}).
 */
final class ClubController extends AbstractController
{
    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly ClubSeasonQuery $query,
        private readonly TeamPlacementQuery $placements,
        private readonly ClubHistoryQuery $history,
    ) {}

    #[Route('/club/{slug}', name: 'app_club_show', methods: ['GET'])]
    public function show(
        #[MapEntity(mapping: ['slug' => 'slug'])]
        Club $club,
        #[MapQueryParameter]
        ?string $season = null,
    ): Response {
        $seasons = $this->seasons->findForClub($club);
        // Default: the current season of the club's region (SPEC §2.9); only seasons of that region.
        $current = $this->seasons->findCurrentOf($club->region);
        $selected = null === $season ? $current ?? $seasons[0] ?? null : $this->seasons->findOneBySlug($season);

        if (null !== $season && $selected?->region !== $club->region) {
            throw $this->createNotFoundException('No such season.');
        }

        $teams = null === $selected ? [] : $this->query->teams($club, $selected);

        return $this->render('club/show.html.twig', [
            'club' => $club,
            'season' => $selected,
            'seasons' => $seasons,
            'contacts' => $this->query->contacts($club),
            'venues' => $this->query->venues($club),
            'teams' => $teams,
            'placements' => $this->placements->forTeams($teams),
            'players' => null === $selected ? [] : $this->query->players($club, $selected, $teams),
        ]);
    }

    /**
     * The club across all seasons: titles and the league teams per season.
     */
    #[Route('/club/{slug}/history', name: 'app_club_history', methods: ['GET'])]
    public function history(#[MapEntity(mapping: ['slug' => 'slug'])] Club $club): Response
    {
        return $this->render('club/history.html.twig', [
            'club' => $club,
            'seasons' => $this->seasons->findForClub($club),
            'history' => $this->history->forClub($club),
        ]);
    }
}
