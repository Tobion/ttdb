<?php

declare(strict_types=1);

namespace App\Controller\ClubAdmin;

use App\Entity\AppUser;
use App\Entity\Club;
use App\Entity\Season;
use App\Repository\ClubRepository;
use App\Repository\CompetitionRepository;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\SeasonRepository;
use App\Repository\TeamRepository;
use App\Repository\TournamentEntryRepository;
use App\Security\Voter\ClubVoter;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Entry point of the club admin area (club admins, SPEC §3). Access: ROLE_CLUB_ADMIN (access_control)
 * and {@see ClubVoter::MANAGE} for the club in the URL.
 */
final class ClubAdminController extends AbstractController
{
    public function __construct(
        private readonly ClubRepository $clubs,
        private readonly SeasonRepository $seasons,
        private readonly PlayerRegistrationRepository $registrations,
        private readonly TeamRepository $teams,
        private readonly CompetitionRepository $competitions,
        private readonly TournamentEntryRepository $tournamentEntries,
        private readonly ClockInterface $clock,
    ) {}

    #[Route('/club-admin', name: 'club_admin_index', methods: ['GET'])]
    public function index(): Response
    {
        $user = $this->getUser();
        \assert($user instanceof AppUser, description: 'access_control requires a logged-in user');

        $clubs = $user->tk ? $this->clubs->findBy([], ['name' => 'ASC']) : $user->administeredClubs();

        if (1 === count($clubs)) {
            return $this->redirectToRoute('club_admin_club', ['clubSlug' => $clubs[0]->slug]);
        }

        return $this->render('club_admin/index.html.twig', ['clubs' => $clubs]);
    }

    #[Route('/club-admin/{clubSlug}', name: 'club_admin_club', methods: ['GET'])]
    public function club(#[MapEntity(mapping: ['clubSlug' => 'slug'])] Club $club, Request $request): Response
    {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);
        $season = self::registrationSeason($club, $request, $this->seasons, $this->clock);

        return $this->render('club_admin/club.html.twig', [
            'club' => $club,
            'season' => $season,
            'registrations' => null === $season ? [] : $this->registrations->findByClubAndSeason($club, $season),
            'teams' => null === $season ? [] : $this->teams->findByClubAndSeason($club, $season),
            // For the team counts: only competitions with teams (not the tournament)
            'competitions' => null === $season ? [] : $this->competitions->findWithTeamsBySeason($season),
            'tournaments' => null === $season ? [] : $this->competitions->findTournamentsBySeason($season),
            'tournament_entries' => null === $season ? [] : $this->tournamentEntries->countByClub($club, $season),
        ]);
    }

    /**
     * The season of the club's region a page refers to (SPEC §2.9): "?season=" or, by default, the newest season
     * open for registration, else the current season, else the region's newest one (e.g. Bern with old seasons
     * only: shown read-only). Null for a season of another region or a region without seasons.
     */
    public static function registrationSeason(
        Club $club,
        Request $request,
        SeasonRepository $seasons,
        ClockInterface $clock,
    ): ?Season {
        $slug = $request->query->getString('season');

        if ('' !== $slug) {
            $season = $seasons->findOneBySlug($slug);

            return $season?->region === $club->region ? $season : null;
        }

        return (
            $seasons->findOpenForRegistration($club->region, $clock->now())[0]
            ?? $seasons->findCurrentOf($club->region)
            ?? $seasons->findOneBy(['region' => $club->region], ['startsOn' => 'DESC'])
        );
    }
}
