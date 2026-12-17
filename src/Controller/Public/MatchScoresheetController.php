<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Scoresheet\PendingScoresheets;
use App\Domain\Scoresheet\ScoresheetStorage;
use App\Domain\Scoresheet\ScoresheetUnreadable;
use App\Entity\AppUser;
use App\Entity\MatchScoresheet;
use App\Entity\TeamMatch;
use App\Form\Match\MatchPlayerChoices;
use App\Form\Match\MatchReportEntry;
use App\Form\Match\ScoresheetImport;
use App\Form\Match\ScoresheetPrefillResult;
use App\Form\Match\ScoresheetUploadForm;
use App\Form\Match\UploadRejected;
use App\Security\Voter\MatchVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

/**
 * Scoresheet photos (SPEC §2.2.4): upload with recognition – then the report is saved right away when nothing
 * needs a check, otherwise a redirect to the edit page, which shows the prefilled, unsaved report form (the
 * photo stays pending until the report is saved) – the
 * saved photos for logged-in users, and deleting them for the TK.
 */
#[Route('/match/{id}/scoresheet', requirements: ['id' => Requirement::UUID])]
final class MatchScoresheetController extends AbstractController
{
    public function __construct(
        private readonly ScoresheetImport $import,
        private readonly ScoresheetStorage $storage,
        private readonly MatchPlayerChoices $playerChoices,
        private readonly ScoresheetUploadForm $uploadForm,
        private readonly PendingScoresheets $pending,
        private readonly MatchReportEntry $reportEntry,
    ) {}

    #[Route('', name: 'app_match_scoresheet', methods: ['POST'])]
    public function upload(#[MapEntity(id: 'id')] TeamMatch $match, Request $request): Response
    {
        if (
            !$this->isGranted(MatchVoter::EDIT, $match)
            && !$this->isGranted(MatchVoter::REPORT, $match)
            && !$this->isGranted(MatchVoter::AMEND, $match)
        ) {
            throw $this->createAccessDeniedException('Only users who may enter the report can upload a scoresheet.');
        }

        if (!$this->uploadForm->isAvailable()) {
            throw $this->createNotFoundException('Scoresheet recognition is not configured.');
        }

        $user = $this->getUser();
        \assert($user instanceof AppUser, description: 'the voters require a logged-in user');

        $players = $this->playerChoices->forMatch($match);

        try {
            $photo = $this->uploadForm->receive($request, $user);
            // Recognition takes ~10–30 s, occasionally more (PHP-FPM's default limit is 30 s).
            set_time_limit(180);
            $prefill = $this->import->import($match, $photo, $user, $players);
        } catch (UploadRejected $exception) {
            foreach ($exception->messages as $message) {
                $this->addFlash('error', $message);
            }

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        } catch (ScoresheetUnreadable) {
            $this->addFlash('error', t('scoresheet.unreadable'));

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        // Post/redirect/get: the edit page shows the prefilled (unsaved) form; a reload doesn't upload again.
        $this->pending->store($request->getSession(), $match->id, $prefill);

        // Nothing to check: saved right away, the user can still change it within 30 minutes.
        $bracketUpdated = $this->reportEntry->saveFromPhoto($match, $prefill, $players);

        if (null !== $bracketUpdated) {
            $this->addFlash('success', t('scoresheet.saved_from_photo', [
                '%time%' => $match->amendableUntil()?->format('H:i'),
            ]));

            if (!$bracketUpdated) {
                $this->addFlash('error', t('cup.bracket_unchanged'));
            }

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        return $this->redirectToRoute('app_match_edit', ['id' => $match->id, 'photo' => 1]);
    }

    /**
     * The uploaded photo of the pending prefill – only for the user who uploaded it (it is in their session).
     */
    #[Route('/pending', name: 'app_match_scoresheet_pending', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function pending(#[MapEntity(id: 'id')] TeamMatch $match, Request $request): Response
    {
        $user = $this->getUser();
        $photo = $this->pending->find(
            $request->getSession(),
            $match->id,
            ScoresheetPrefillResult::class,
            $user instanceof AppUser ? $user : null,
        )?->photo;

        if (null === $photo || !$this->storage->hasTemporary($photo)) {
            throw $this->createNotFoundException('No pending scoresheet photo.');
        }

        return new ScoresheetPhotoResponse($this->storage->temporaryPath($photo));
    }

    /**
     * The TK removes a photo (e.g. the wrong one was saved with the report).
     */
    #[Route(
        '/{scoresheet}/delete',
        name: 'app_match_scoresheet_delete',
        requirements: ['scoresheet' => Requirement::UUID],
        methods: ['POST'],
    )]
    #[IsGranted('ROLE_TK')]
    public function delete(
        #[MapEntity(id: 'id')]
        TeamMatch $match,
        #[MapEntity(id: 'scoresheet')]
        MatchScoresheet $scoresheet,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$scoresheet->match->id->equals($match->id)) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid(
            'delete-scoresheet-' . $scoresheet->id->toRfc4122(),
            (string) $request->request->get('_token'),
        )) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->storage->delete($scoresheet);
        $entityManager->remove($scoresheet);
        $entityManager->flush();
        $this->addFlash('success', t('scoresheet.deleted'));

        return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
    }

    #[Route(
        '/{scoresheet}',
        name: 'app_match_scoresheet_photo',
        requirements: ['scoresheet' => Requirement::UUID],
        methods: ['GET'],
    )]
    #[IsGranted('ROLE_USER')]
    public function photo(
        #[MapEntity(id: 'id')]
        TeamMatch $match,
        #[MapEntity(id: 'scoresheet')]
        MatchScoresheet $scoresheet,
    ): Response {
        if (!$scoresheet->match->id->equals($match->id)) {
            throw $this->createNotFoundException();
        }

        return new ScoresheetPhotoResponse($this->storage->path($scoresheet));
    }
}
