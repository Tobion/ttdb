<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\MatchDate\PairingAnnouncement;
use App\Entity\AppUser;
use App\Entity\TeamMatch;
use App\Form\Match\AdminChangeResult;
use App\Form\Match\MatchAdminChanges;
use App\Form\Match\MatchAdminData;
use App\Form\Match\MatchAdminType;
use App\Query\MatchReportQuery;
use App\Repository\TeamMatchRepository;
use App\Security\Voter\MatchVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

use function Symfony\Component\Translation\t;

/**
 * "Spiel verwalten" (SPEC §4): the TK sets date, venue, status (incl. forfeit) and the public note of a match –
 * apart from the report form, which others watch or fill in on the same device.
 */
final class MatchManageController extends AbstractController
{
    public function __construct(
        private readonly MatchReportQuery $reports,
        private readonly TeamMatchRepository $matches,
        private readonly MatchAdminChanges $changes,
        private readonly PairingAnnouncement $pairings,
        private readonly EntityManagerInterface $entityManager,
        private readonly FormFactoryInterface $formFactory,
    ) {}

    #[Route(
        '/match/{id}/manage',
        name: 'app_match_manage',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET', 'POST'],
    )]
    public function __invoke(
        #[MapEntity(id: 'id')]
        TeamMatch $match,
        Request $request,
        #[CurrentUser]
        ?AppUser $user,
    ): Response {
        if (!$this->isGranted(MatchVoter::VIEW, $match)) {
            throw $this->createNotFoundException('The bracket is not published yet.');
        }

        $this->denyAccessUnlessGranted(MatchVoter::EDIT, $match);
        $this->matches->loadDetails($match);

        $data = MatchAdminData::fromMatch($match);
        $form = $this->formFactory->createNamed('match_admin', MatchAdminType::class, $data, ['match' => $match]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $result = $this->changes->apply($match, $data, $form, $user);

            if (AdminChangeResult::Rejected !== $result) {
                $this->entityManager->flush();
                $this->pairings->resultChanged($match);
                $this->addFlash('success', t('match.admin_saved'));

                if (AdminChangeResult::AppliedBracketUnchanged === $result) {
                    // The next cup match was already played: the TK fixes the bracket by hand.
                    $this->addFlash('error', t('cup.bracket_unchanged'));
                }

                return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
            }
        }

        return $this->render(
            'match/manage.html.twig',
            ['report' => $this->reports->forMatch($match), 'form' => $form],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }
}
