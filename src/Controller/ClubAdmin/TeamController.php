<?php

declare(strict_types=1);

namespace App\Controller\ClubAdmin;

use App\Domain\Competition\CompetitionType;
use App\Domain\Match\Side;
use App\Domain\Team\PlayerInOtherTeam;
use App\Domain\Team\TeamCreator;
use App\Domain\Team\TeamNumberTaken;
use App\Domain\Team\TeamRoster;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\PlayerRegistration;
use App\Entity\Team;
use App\Entity\Venue;
use App\Form\Club\TeamData;
use App\Form\Club\TeamType;
use App\Repository\CompetitionRepository;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\SeasonRepository;
use App\Repository\TeamRepository;
use App\Security\Voter\ClubVoter;
use App\Security\Voter\SeasonVoter;
use App\Security\Voter\TeamVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * League and cup teams of a club (team registration with regular players, venue and captain) until the
 * regular registration deadline; a team is fixed once the TK assigned it to a category or group.
 */
#[Route('/club-admin/{clubSlug}/teams')]
final class TeamController extends AbstractController
{
    public function __construct(
        private readonly TeamCreator $teamCreator,
        private readonly TeamRoster $roster,
        private readonly TeamRepository $teams,
        private readonly CompetitionRepository $competitions,
        private readonly PlayerRegistrationRepository $registrations,
        private readonly SeasonRepository $seasons,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {}

    #[Route('', name: 'club_admin_teams', methods: ['GET'])]
    public function list(#[MapEntity(mapping: ['clubSlug' => 'slug'])] Club $club, Request $request): Response
    {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);
        $season = ClubAdminController::registrationSeason(
            $club,
            $request,
            $this->seasons,
            $this->clock,
        ) ?? throw $this->createNotFoundException('No season.');

        return $this->render('club_admin/teams.html.twig', [
            'club' => $club,
            'season' => $season,
            'competitions' => $this->competitions->findWithTeamsBySeason($season),
            'teams' => $this->teams->findByClubAndSeason($club, $season),
            'can_register' => $this->isGranted(SeasonVoter::REGISTER_TEAMS, $season),
        ]);
    }

    #[Route('/new/{competition}', name: 'club_admin_teams_new', methods: ['GET', 'POST'])]
    public function new(
        #[MapEntity(mapping: ['clubSlug' => 'slug'])]
        Club $club,
        #[MapEntity(id: 'competition')]
        Competition $competition,
        Request $request,
    ): Response {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);

        if (!$competition->type->hasTeams()) {
            throw $this->createNotFoundException('Tournaments have player entries, not teams.');
        }

        if ($competition->season->region !== $club->region) {
            throw $this->createNotFoundException('A competition of another region.');
        }

        $this->denyAccessUnlessGranted(SeasonVoter::REGISTER_TEAMS, $competition->season);
        $data = new TeamData();
        $data->number = $this->teamCreator->nextNumber($competition, $club);
        $form = $this->teamForm($club, $competition, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && $this->playersAvailable($competition, $data, $form)) {
            try {
                $team = $this->teamCreator->create($competition, $club, (int) $data->number);
                $this->apply($team, $data);
                $this->entityManager->flush();
                $this->addFlash('success', t('club_admin.team.created', ['%team%' => $team->name]));

                return $this->redirectToList($club, $competition);
            } catch (TeamNumberTaken $exception) {
                $this->numberTaken($form, $exception);
            }
        }

        return $this->renderForm($club, $competition, null, $form);
    }

    #[Route('/{id}/edit', name: 'club_admin_teams_edit', methods: ['GET', 'POST'])]
    public function edit(
        #[MapEntity(mapping: ['clubSlug' => 'slug'])]
        Club $club,
        #[MapEntity(id: 'id')]
        Team $team,
        Request $request,
    ): Response {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);

        if (!$team->club->id->equals($club->id)) {
            throw $this->createNotFoundException('No such team of the club.');
        }

        $this->denyAccessUnlessGranted(TeamVoter::EDIT, $team);

        $data = TeamData::fromEntity($team);
        $form = $this->teamForm($club, $team->competition, $data);
        $form->handleRequest($request);

        if (
            $form->isSubmitted()
            && $form->isValid()
            && $this->playersAvailable($team->competition, $data, $form, $team)
        ) {
            try {
                $this->teamCreator->renumber($team, (int) $data->number);
                $this->apply($team, $data);
                $this->entityManager->flush();
                $this->addFlash('success', t('club_admin.team.saved', ['%team%' => $team->name]));

                return $this->redirectToList($club, $team->competition);
            } catch (TeamNumberTaken $exception) {
                $this->numberTaken($form, $exception);
            }
        }

        return $this->renderForm($club, $team->competition, $team, $form);
    }

    private function playersAvailable(
        Competition $competition,
        TeamData $data,
        FormInterface $form,
        ?Team $team = null,
    ): bool {
        try {
            $this->roster->ensureAvailable($competition, $data->players(), $team);
        } catch (PlayerInOtherTeam $exception) {
            $form->addError(new FormError($this->translator->trans(
                'team.player_in_other_team',
                ['%player%' => $exception->player->person->fullName, '%team%' => $exception->otherTeam->name],
                'validators',
            )));

            return false;
        }

        return true;
    }

    private function numberTaken(FormInterface $form, TeamNumberTaken $exception): void
    {
        $form->get('number')->addError(new FormError($this->translator->trans(
            'team.number_taken',
            ['%team%' => $exception->existing->name],
            'validators',
        )));
    }

    private function apply(Team $team, TeamData $data): void
    {
        $this->roster->assign($team, $data->players());
        $team->changeContact($data->captain, $data->venue);
    }

    private function teamForm(Club $club, Competition $competition, TeamData $data): FormInterface
    {
        return $this->createForm(TeamType::class, $data, [
            'players' => array_map(
                static fn(PlayerRegistration $registration): \App\Entity\Player => $registration->player,
                $this->registrations->findByClubAndSeason($club, $competition->season),
            ),
            'venues' => array_values($club->venues->filter(static fn(Venue $venue): bool => $venue->active)->toArray()),
            'player_count' => count($competition->format->positions(Side::Home)),
            'league' => CompetitionType::League === $competition->type,
        ]);
    }

    private function renderForm(Club $club, Competition $competition, ?Team $team, FormInterface $form): Response
    {
        return $this->render(
            'club_admin/team_form.html.twig',
            [
                'needs_venue' =>
                    CompetitionType::League === $competition->type
                        && $club->venues->filter(static fn(Venue $venue): bool => $venue->active)->isEmpty(),
                'club' => $club,
                'competition' => $competition,
                'team' => $team,
                'form' => $form,
            ],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    private function redirectToList(Club $club, Competition $competition): Response
    {
        return $this->redirectToRoute('club_admin_teams', [
            'clubSlug' => $club->slug,
            'season' => $competition->season->slug,
        ]);
    }
}
