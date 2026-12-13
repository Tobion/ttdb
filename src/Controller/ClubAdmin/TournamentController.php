<?php

declare(strict_types=1);

namespace App\Controller\ClubAdmin;

use App\Domain\Tournament\TournamentImpossible;
use App\Domain\Tournament\TournamentRegistration;
use App\Entity\AppUser;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\TournamentEntry;
use App\Repository\CompetitionRepository;
use App\Repository\SeasonRepository;
use App\Repository\TournamentEntryRepository;
use App\Security\Voter\ClubVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

use function Symfony\Component\Translation\t;

/**
 * Club admins register their club's players for tournaments (SPEC §2.3) until the deadline; the
 * category follows from the classification (or the TK assigns it later).
 */
#[Route('/club-admin/{clubSlug}/tournaments')]
final class TournamentController extends AbstractController
{
    public function __construct(
        private readonly TournamentRegistration $registration,
        private readonly TournamentEntryRepository $entries,
        private readonly CompetitionRepository $competitions,
        private readonly SeasonRepository $seasons,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {}

    #[Route('', name: 'club_admin_tournaments', methods: ['GET'])]
    public function list(#[MapEntity(mapping: ['clubSlug' => 'slug'])] Club $club, Request $request): Response
    {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);
        $season = ClubAdminController::registrationSeason(
            $club,
            $request,
            $this->seasons,
            $this->clock,
        ) ?? throw $this->createNotFoundException('No season.');
        $tournaments = $this->competitions->findTournamentsBySeason($season);
        $sections = [];

        foreach ($tournaments as $tournament) {
            $sections[] = [
                'tournament' => $tournament,
                'open' => $tournament->isTournamentRegistrationOpen($this->clock->now()),
                // The TK registers and withdraws players also after the deadline and in past seasons.
                'can_register' =>
                    $tournament->isTournamentRegistrationOpen($this->clock->now()) || $this->isGranted('ROLE_TK'),
                'entries' => array_values(array_filter(
                    $this->entries->findBy(['competition' => $tournament]),
                    fn(TournamentEntry $entry): bool => $this->isOfClub($entry, $club),
                )),
                'candidates' => $this->registration->candidates($tournament, $club),
            ];
        }

        return $this->render('club_admin/tournaments.html.twig', [
            'club' => $club,
            'season' => $season,
            'sections' => $sections,
        ]);
    }

    #[Route(
        '/{id}/register',
        name: 'club_admin_tournaments_register',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function register(
        #[MapEntity(mapping: ['clubSlug' => 'slug'])]
        Club $club,
        #[MapEntity(id: 'id')]
        Competition $tournament,
        Request $request,
    ): Response {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);

        if ($tournament->season->region !== $club->region) {
            throw $this->createNotFoundException('A tournament of another region.');
        }

        $this->assertToken($request);
        $chosen = $request->request->all('players');
        $players = array_values(array_filter(
            $this->registration->candidates($tournament, $club),
            static fn(Player $player): bool => in_array($player->id->toRfc4122(), $chosen, strict: true),
        ));

        try {
            $entries = $this->registration->register($tournament, $club, $players, $this->user());
            $this->entityManager->flush();
            $this->addFlash('success', t('club_admin.tournament.registered', ['%count%' => count($entries)]));
        } catch (TournamentImpossible $exception) {
            $this->addFlash('error', t('tournament.impossible_reason.' . $exception->reason, domain: 'admin'));
        }

        return $this->redirectToRoute('club_admin_tournaments', [
            'clubSlug' => $club->slug,
            'season' => $tournament->season->slug,
        ]);
    }

    #[Route(
        '/entry/{id}/withdraw',
        name: 'club_admin_tournaments_withdraw',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function withdraw(
        #[MapEntity(mapping: ['clubSlug' => 'slug'])]
        Club $club,
        #[MapEntity(id: 'id')]
        TournamentEntry $entry,
        Request $request,
    ): Response {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);
        $this->assertToken($request);

        if (!$this->isOfClub($entry, $club)) {
            throw $this->createNotFoundException('Not a player of the club.');
        }

        try {
            $this->registration->withdraw($entry, $this->user());
            $this->entityManager->flush();
            $this->addFlash('success', t('club_admin.tournament.withdrawn', [
                '%player%' => $entry->player->person->fullName,
            ]));
        } catch (TournamentImpossible $exception) {
            $this->addFlash('error', t('tournament.impossible_reason.' . $exception->reason, domain: 'admin'));
        }

        return $this->redirectToRoute('club_admin_tournaments', [
            'clubSlug' => $club->slug,
            'season' => $entry->competition->season->slug,
        ]);
    }

    private function isOfClub(TournamentEntry $entry, Club $club): bool
    {
        return in_array(
            $entry->player->id->toRfc4122(),
            array_map(
                static fn(Player $player): string => $player->id->toRfc4122(),
                $this->registration->clubPlayers($entry->competition, $club),
            ),
            strict: true,
        );
    }

    private function assertToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('club-admin-tournament', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    private function user(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
    }
}
