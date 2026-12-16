<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Print\PdfRenderer;
use App\Domain\Print\QrCodeImage;
use App\Entity\TournamentGroup;
use App\Query\TournamentView;
use App\Security\Voter\TournamentGroupVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * The sheet of a tournament group to print and fill in by hand (SPEC §2.3): always blank, also once results are
 * entered. Its QR code opens the group page.
 */
final class TournamentScoresheetController extends AbstractController
{
    #[Route(
        '/tournament-group/{id}/scoresheet.pdf',
        name: 'app_tournament_group_scoresheet',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
    )]
    public function __invoke(
        #[MapEntity(id: 'id')]
        TournamentGroup $group,
        Request $request,
        TournamentView $view,
        PdfRenderer $pdf,
    ): Response {
        if (!$this->isGranted(TournamentGroupVoter::VIEW, $group)) {
            throw $this->createNotFoundException('The group is not published yet.');
        }

        $url = $this->generateUrl('app_tournament_group', ['id' => $group->id], UrlGeneratorInterface::ABSOLUTE_URL);
        $html = $this->renderView('print/tournament_group.html.twig', [
            'group' => $group,
            'domain' => $request->getHost(),
            'qr_code' => QrCodeImage::dataUri($url),
            ...$view->group($group),
        ]);

        return new Response($pdf->render($html), headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, 'matchblatt.pdf'),
        ]);
    }
}
