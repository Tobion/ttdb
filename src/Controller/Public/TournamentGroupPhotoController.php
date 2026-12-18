<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Scoresheet\PendingScoresheets;
use App\Domain\Scoresheet\ScoresheetStorage;
use App\Domain\Scoresheet\ScoresheetUnreadable;
use App\Entity\AppUser;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupScoresheet;
use App\Form\Match\ScoresheetUploadForm;
use App\Form\Match\UploadRejected;
use App\Form\Tournament\GroupResultEntry;
use App\Form\Tournament\GroupScoresheetImport;
use App\Form\Tournament\GroupScoresheetPrefillResult;
use App\Repository\TournamentGroupRepository;
use App\Security\Voter\TournamentGroupVoter;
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
 * Photos of the filled-in sheet of a tournament group (SPEC §2.3), like {@see MatchScoresheetController}: upload
 * with recognition, then the results saved right away when nothing needs a check, otherwise the prefilled, unsaved
 * result form; the saved photos for logged-in users, and deleting
 * them for the TK. The sheet to print: {@see TournamentScoresheetController}.
 */
#[Route('/tournament-group/{id}/scoresheet', requirements: ['id' => Requirement::UUID])]
final class TournamentGroupPhotoController extends AbstractController
{
    public function __construct(
        private readonly ScoresheetStorage $storage,
        private readonly PendingScoresheets $pending,
        private readonly ScoresheetUploadForm $uploadForm,
        private readonly GroupScoresheetImport $import,
        private readonly TournamentGroupRepository $groups,
        private readonly GroupResultEntry $resultEntry,
    ) {}

    #[Route('', name: 'app_tournament_group_photo', methods: ['POST'])]
    public function upload(#[MapEntity(id: 'id')] TournamentGroup $group, Request $request): Response
    {
        if (
            !$this->isGranted(TournamentGroupVoter::REPORT, $group)
            && !$this->isGranted(TournamentGroupVoter::AMEND, $group)
            && !$this->isGranted(TournamentGroupVoter::EDIT, $group)
        ) {
            throw $this->createAccessDeniedException('Only users who may enter the results can upload a photo.');
        }

        if (!$this->uploadForm->isAvailable()) {
            throw $this->createNotFoundException('Scoresheet recognition is not configured.');
        }

        $user = $this->getUser();
        \assert($user instanceof AppUser, description: 'the voter requires a logged-in user');

        try {
            $photo = $this->uploadForm->receive($request, $user);
            $this->groups->loadDetails($group);
            // Recognition takes ~10–30 s, occasionally more (PHP-FPM's default limit is 30 s).
            set_time_limit(180);
            $prefill = $this->import->import($group, $photo, $user);
        } catch (UploadRejected $exception) {
            foreach ($exception->messages as $message) {
                $this->addFlash('error', $message);
            }

            return $this->redirectToRoute('app_tournament_group', ['id' => $group->id]);
        } catch (ScoresheetUnreadable) {
            $this->addFlash('error', t('scoresheet.group.unreadable'));

            return $this->redirectToRoute('app_tournament_group', ['id' => $group->id]);
        }

        $this->pending->store($request->getSession(), $group->id, $prefill);

        // Nothing to check: saved right away, the user can still change it within 30 minutes.
        if ($this->resultEntry->saveFromPhoto($group, $prefill)) {
            $this->addFlash('success', t('scoresheet.group.saved_from_photo', [
                '%time%' => $group->amendableUntil()?->format('H:i'),
            ]));

            return $this->redirectToRoute('app_tournament_group', ['id' => $group->id]);
        }

        return $this->redirectToRoute('app_tournament_group_edit', ['id' => $group->id, 'photo' => 1]);
    }

    /**
     * The uploaded photo of the pending prefill – only for the user who uploaded it (it is in their session).
     */
    #[Route('/pending', name: 'app_tournament_group_photo_pending', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function pending(#[MapEntity(id: 'id')] TournamentGroup $group, Request $request): Response
    {
        $user = $this->getUser();
        $photo = $this->pending->find(
            $request->getSession(),
            $group->id,
            GroupScoresheetPrefillResult::class,
            $user instanceof AppUser ? $user : null,
        )?->photo;

        if (null === $photo || !$this->storage->hasTemporary($photo)) {
            throw $this->createNotFoundException('No pending scoresheet photo.');
        }

        return new ScoresheetPhotoResponse($this->storage->temporaryPath($photo));
    }

    #[Route(
        '/{scoresheet}/delete',
        name: 'app_tournament_group_photo_delete',
        requirements: ['scoresheet' => Requirement::UUID],
        methods: ['POST'],
    )]
    #[IsGranted('ROLE_TK')]
    public function delete(
        #[MapEntity(id: 'id')]
        TournamentGroup $group,
        #[MapEntity(id: 'scoresheet')]
        TournamentGroupScoresheet $scoresheet,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$scoresheet->tournamentGroup->id->equals($group->id)) {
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

        return $this->redirectToRoute('app_tournament_group', ['id' => $group->id]);
    }

    #[Route(
        '/{scoresheet}',
        name: 'app_tournament_group_photo_show',
        requirements: ['scoresheet' => Requirement::UUID],
        methods: ['GET'],
    )]
    #[IsGranted('ROLE_USER')]
    public function show(
        #[MapEntity(id: 'id')]
        TournamentGroup $group,
        #[MapEntity(id: 'scoresheet')]
        TournamentGroupScoresheet $scoresheet,
    ): Response {
        if (!$scoresheet->tournamentGroup->id->equals($group->id)) {
            throw $this->createNotFoundException();
        }

        return new ScoresheetPhotoResponse($this->storage->path($scoresheet));
    }
}
