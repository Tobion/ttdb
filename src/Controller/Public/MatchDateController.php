<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\MatchDate\MatchDateAgreement;
use App\Entity\AppUser;
use App\Entity\TeamMatch;
use App\Form\Match\MatchDateData;
use App\Form\Match\MatchDateType;
use App\Query\MatchReportQuery;
use App\Security\Voter\MatchVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

use function Symfony\Component\Translation\t;

/**
 * Cup: the teams enter the date they agreed on (SPEC §2.4 "Arranging the date").
 */
final class MatchDateController extends AbstractController
{
    public function __construct(
        private readonly MatchReportQuery $reports,
        private readonly MatchDateAgreement $agreement,
    ) {}

    #[Route(
        '/match/{id}/dates',
        name: 'app_match_dates',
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

        // Anonymous: to the login and back here.
        if (null === $user) {
            throw $this->createAccessDeniedException();
        }

        // E.g. from an older e-mail: meanwhile there is a result or the TK has set the date.
        if (!$this->isGranted(MatchVoter::ARRANGE_DATE, $match)) {
            $this->addFlash('error', t('match.date.not_allowed'));

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        $data = MatchDateData::forMatch($match);
        $form = $this->createForm(MatchDateType::class, $data, ['match' => $match])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $data->scheduledAt) {
            $this->agreement->enter($match, $data->scheduledAt, $data->venue, $user);
            $this->addFlash('success', t('match.date.saved'));

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        return $this->render('match/dates.html.twig', [
            'report' => $this->reports->forMatch($match),
            'form' => $form,
        ]);
    }
}
