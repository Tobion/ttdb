<?php

declare(strict_types=1);

namespace App\Controller\ClubAdmin;

use App\Domain\Player\CurrentClassification;
use App\Domain\Player\PlayerRegistrar;
use App\Entity\AppUser;
use App\Entity\Club;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Form\Club\NewPlayerData;
use App\Form\Club\NewPlayerType;
use App\Form\Club\PlayerChoiceType;
use App\Form\Club\PlayerPersonData;
use App\Form\Club\PlayerPersonType;
use App\Repository\AppUserRepository;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\PlayerRepository;
use App\Repository\SeasonRepository;
use App\Security\Voter\ClubVoter;
use App\Security\Voter\PlayerRegistrationVoter;
use App\Security\Voter\SeasonVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

use function Symfony\Component\Translation\t;

/**
 * Player registrations of a club for a season (Meldeliste, WR 27).
 */
#[Route('/club-admin/{clubSlug}/players')]
final class PlayerController extends AbstractController
{
    public function __construct(
        private readonly PlayerRegistrar $registrar,
        private readonly PlayerRegistrationRepository $registrations,
        private readonly PlayerRepository $players,
        private readonly SeasonRepository $seasons,
        private readonly AppUserRepository $users,
        private readonly CurrentClassification $currentClassification,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {}

    #[Route('', name: 'club_admin_players', methods: ['GET'])]
    public function list(#[MapEntity(mapping: ['clubSlug' => 'slug'])] Club $club, Request $request): Response
    {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);
        $season = $this->season($club, $request);
        $registrations = $this->registrations->findByClubAndSeason($club, $season);
        $editable = array_filter($registrations, fn(PlayerRegistration $registration): bool => $this->isGranted(
            PlayerRegistrationVoter::EDIT_PERSON,
            $registration,
        ));

        return $this->render('club_admin/players.html.twig', [
            'club' => $club,
            'season' => $season,
            'seasons' => $this->seasons->findBy([], ['startsOn' => 'DESC']),
            'registrations' => $registrations,
            'classifications' => array_map(
                fn(PlayerRegistration $registration): ?\App\Entity\Classification => $this->currentClassification->of(
                    $registration->player,
                    $season,
                ),
                $registrations,
            ),
            // Contact data only where the user may see and change it; none in a season that is over.
            'shows_contact' => [] !== $editable,
            'without_email' => count(array_filter(
                $editable,
                static fn(PlayerRegistration $registration): bool => null === $registration->player->person->email,
            )),
            'can_register' => $this->isGranted(SeasonVoter::REGISTER_PLAYERS, $season),
            // Past the regular deadline (Meldeschluss): only late registrations (Nachmeldungen).
            'late_period' => !$season->isTeamRegistrationOpen($this->clock->now()),
        ]);
    }

    #[Route('/carry-over', name: 'club_admin_players_carry_over', methods: ['GET', 'POST'])]
    public function carryOver(#[MapEntity(mapping: ['clubSlug' => 'slug'])] Club $club, Request $request): Response
    {
        $season = $this->writableSeason($club, $request);
        $previous = $this->seasons->findPrevious($season);
        $candidates = null === $previous ? [] : $this->players->findRegisteredButNotIn($club, $previous, $season);

        $form = $this->createForm(PlayerChoiceType::class, null, ['players' => $candidates, 'multiple' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $selected = self::selectedPlayers($form);

            foreach ($selected as $player) {
                $this->registrar->registerExisting($player, $club, $season, $this->user());
            }

            $this->entityManager->flush();
            $this->addFlash('success', t('club_admin.player.registered_count', ['%count%' => count($selected)]));

            return $this->redirectToList($club, $season);
        }

        return $this->render(
            'club_admin/player_carry_over.html.twig',
            [
                'club' => $club,
                'season' => $season,
                'previous' => $previous,
                'form' => $form,
                'has_candidates' => [] !== $candidates,
            ],
            self::formResponse($form),
        );
    }

    #[Route('/register', name: 'club_admin_players_register', methods: ['GET', 'POST'])]
    public function registerExisting(
        #[MapEntity(mapping: ['clubSlug' => 'slug'])]
        Club $club,
        Request $request,
    ): Response {
        $season = $this->writableSeason($club, $request);
        $form = $this->createForm(PlayerChoiceType::class, null, [
            'players' => $this->players->findNotRegisteredIn($season),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            foreach (self::selectedPlayers($form) as $player) {
                $this->registrar->registerExisting($player, $club, $season, $this->user());
            }

            $this->entityManager->flush();
            $this->addFlash('success', t('club_admin.player.registered_count', ['%count%' => 1]));

            return $this->redirectToList($club, $season);
        }

        return $this->render(
            'club_admin/player_register.html.twig',
            [
                'club' => $club,
                'season' => $season,
                'form' => $form,
            ],
            self::formResponse($form),
        );
    }

    #[Route('/new', name: 'club_admin_players_new', methods: ['GET', 'POST'])]
    public function new(#[MapEntity(mapping: ['clubSlug' => 'slug'])] Club $club, Request $request): Response
    {
        $season = $this->writableSeason($club, $request);
        $data = new NewPlayerData();
        $form = $this->createForm(NewPlayerType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->registrar->registerNew(
                $data->createPerson(),
                (int) $data->classification,
                $club,
                $season,
                $this->user(),
            );
            $this->entityManager->flush();
            $this->addFlash('success', t('club_admin.player.registered_count', ['%count%' => 1]));

            return $this->redirectToList($club, $season);
        }

        return $this->render(
            'club_admin/player_new.html.twig',
            [
                'club' => $club,
                'season' => $season,
                'form' => $form,
            ],
            self::formResponse($form),
        );
    }

    /**
     * Changes the person's data maintained by the club; the login e-mail of an account stays the same (SPEC §3).
     */
    #[Route(
        '/{id}/edit',
        name: 'club_admin_players_edit',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET', 'POST'],
    )]
    public function edit(
        #[MapEntity(mapping: ['clubSlug' => 'slug'])]
        Club $club,
        #[MapEntity(id: 'id')]
        PlayerRegistration $registration,
        Request $request,
    ): Response {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);

        if (!$registration->club->id->equals($club->id)) {
            throw $this->createNotFoundException('No such registration of the club.');
        }

        $this->denyAccessUnlessGranted(PlayerRegistrationVoter::EDIT_PERSON, $registration);
        $person = $registration->player->person;
        $data = PlayerPersonData::fromEntity($person);
        $form = $this->createForm(PlayerPersonType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data->applyTo($person);
            $this->entityManager->flush();
            $this->addFlash('success', t('club_admin.player.saved', ['%player%' => $person->fullName]));

            return $this->redirectToList($club, $registration->season);
        }

        return $this->render(
            'club_admin/player_edit.html.twig',
            [
                'club' => $club,
                'season' => $registration->season,
                'person' => $person,
                'has_account' => null !== $this->users->findOneBy(['person' => $person]),
                'form' => $form,
            ],
            self::formResponse($form),
        );
    }

    #[Route('/{id}/withdraw', name: 'club_admin_players_withdraw', methods: ['POST'])]
    public function withdraw(
        #[MapEntity(mapping: ['clubSlug' => 'slug'])]
        Club $club,
        #[MapEntity(id: 'id')]
        PlayerRegistration $registration,
        Request $request,
    ): Response {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);

        if (!$registration->club->id->equals($club->id) || $registration->confirmed) {
            throw $this->createAccessDeniedException('Only pending registrations of the own club can be withdrawn.');
        }

        if (!$this->isCsrfTokenValid(
            'withdraw-' . $registration->id->toRfc4122(),
            $request->request->getString('_token'),
        )) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->registrar->withdraw($registration);
        $this->entityManager->flush();
        $this->addFlash('success', t('club_admin.player.withdrawn', [
            '%player%' => $registration->player->person->fullName,
        ]));

        return $this->redirectToList($club, $registration->season);
    }

    private function season(Club $club, Request $request): Season
    {
        return (
            ClubAdminController::registrationSeason(
                $club,
                $request,
                $this->seasons,
                $this->clock,
            ) ?? throw $this->createNotFoundException('No season.')
        );
    }

    private function writableSeason(Club $club, Request $request): Season
    {
        $this->denyAccessUnlessGranted(ClubVoter::MANAGE, $club);
        $season = $this->season($club, $request);
        $this->denyAccessUnlessGranted(SeasonVoter::REGISTER_PLAYERS, $season);

        return $season;
    }

    private function user(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
    }

    private function redirectToList(Club $club, Season $season): Response
    {
        return $this->redirectToRoute('club_admin_players', ['clubSlug' => $club->slug, 'season' => $season->slug]);
    }

    /**
     * @return list<Player>
     */
    private static function selectedPlayers(FormInterface $form): array
    {
        return self::players($form->get('players')->getData());
    }

    /**
     * @return list<Player>
     */
    private static function players(mixed $selection): array
    {
        if ($selection instanceof Player) {
            return [$selection];
        }

        return array_values(array_filter(
            is_iterable($selection) ? iterator_to_array($selection, preserve_keys: false) : [],
            static fn(mixed $player): bool => $player instanceof Player,
        ));
    }

    private static function formResponse(FormInterface $form): Response
    {
        return new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }
}
