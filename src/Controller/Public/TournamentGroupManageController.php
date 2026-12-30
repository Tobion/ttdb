<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\ResultNotification\ResultNotifier;
use App\Entity\AppUser;
use App\Entity\TournamentGroup;
use App\Form\Tournament\GroupAdminChanges;
use App\Form\Tournament\GroupAdminData;
use App\Form\Tournament\GroupAdminType;
use App\Repository\TournamentGroupRepository;
use App\Security\Voter\TournamentGroupVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

use function Symfony\Component\Translation\t;

/**
 * "Gruppe verwalten" (SPEC §2.3): the TK sets name, evening, venue, group leader and the players' statuses of a tournament
 * group – apart from the results, as for matches ({@see MatchManageController}).
 */
final class TournamentGroupManageController extends AbstractController
{
    public function __construct(
        private readonly TournamentGroupRepository $groups,
        private readonly GroupAdminChanges $changes,
        private readonly ResultNotifier $notifier,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    #[Route(
        '/tournament-group/{id}/manage',
        name: 'app_tournament_group_manage',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET', 'POST'],
    )]
    public function __invoke(
        #[MapEntity(id: 'id')]
        TournamentGroup $group,
        Request $request,
        #[CurrentUser]
        ?AppUser $user,
    ): Response {
        if (!$this->isGranted(TournamentGroupVoter::VIEW, $group)) {
            throw $this->createNotFoundException('The group is not published yet.');
        }

        $this->denyAccessUnlessGranted(TournamentGroupVoter::EDIT, $group);
        $this->groups->loadDetails($group);

        $data = GroupAdminData::fromGroup($group);
        $form = $this->createForm(GroupAdminType::class, $data, [
            'group' => $group,
            'venues' => $this->changes->venues($group),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $completed = $this->changes->apply($group, $data, $user);
            $this->entityManager->flush();

            if ($completed) {
                $this->notifier->groupCompleted($group, $user);
            }

            $this->addFlash('success', t('tournament.admin_saved'));

            return $this->redirectToRoute('app_tournament_group', ['id' => $group->id]);
        }

        return $this->render(
            'tournament/group_manage.html.twig',
            ['group' => $group, 'form' => $form],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }
}
