<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Scoresheet\ScoresheetStorage;
use App\Domain\Scoresheet\ScoresheetUnreadable;
use App\Entity\AppUser;
use App\Entity\MatchScoresheet;
use App\Entity\TeamMatch;
use App\Form\Match\MatchPlayerChoices;
use App\Form\Match\ScoresheetImport;
use App\Form\Match\ScoresheetPrefillResult;
use App\Form\Match\ScoresheetUploadType;
use App\Security\Voter\MatchVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function Symfony\Component\Translation\t;

/**
 * Scoresheet photos (SPEC §2.2.4): upload with recognition – then a redirect to the edit page, which
 * shows the prefilled, unsaved report form – and the stored photos for logged-in users.
 */
#[Route('/match/{id}/scoresheet', requirements: ['id' => Requirement::UUID])]
final class MatchScoresheetController extends AbstractController
{
    public function __construct(
        private readonly ScoresheetImport $import,
        private readonly ScoresheetStorage $storage,
        private readonly MatchPlayerChoices $playerChoices,
        private readonly FormFactoryInterface $formFactory,
        #[Autowire(service: 'limiter.scoresheet_recognition')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {}

    #[Route('', name: 'app_match_scoresheet', methods: ['POST'])]
    public function upload(#[MapEntity(id: 'id')] TeamMatch $match, Request $request): Response
    {
        if (!$this->isGranted(MatchVoter::EDIT, $match) && !$this->isGranted(MatchVoter::REPORT, $match)) {
            throw $this->createAccessDeniedException('Only users who may enter the report can upload a scoresheet.');
        }

        if (!$this->import->isAvailable()) {
            throw $this->createNotFoundException('Scoresheet recognition is not configured.');
        }

        $user = $this->getUser();
        \assert($user instanceof AppUser, description: 'the voters require a logged-in user');
        $form = $this->formFactory->createNamed('scoresheet', ScoresheetUploadType::class);
        $form->handleRequest($request);
        $photo = self::uploadedFile($form->get('photo')->getData());

        if (!$form->isSubmitted() || !$form->isValid() || null === $photo) {
            foreach ($form->getErrors(deep: true) as $error) {
                $this->addFlash('error', $error->getMessage());
            }

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        if (!$this->limiter->create($user->id->toRfc4122())->consume()->isAccepted()) {
            $this->addFlash('error', t('scoresheet.rate_limited'));

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        // Recognition takes ~10–30 s, occasionally more (PHP-FPM's default limit is 30 s).
        set_time_limit(180);

        try {
            $prefill = $this->import->import($match, $photo, $user, $this->playerChoices->forMatch($match));
        } catch (ScoresheetUnreadable) {
            $this->addFlash('error', t('scoresheet.unreadable'));

            return $this->redirectToRoute('app_match_show', ['id' => $match->id]);
        }

        // Post/redirect/get: the edit page shows the prefilled (unsaved) form; a reload doesn't upload again.
        $request->getSession()->set(ScoresheetPrefillResult::sessionKey($match), $prefill);

        return $this->redirectToRoute('app_match_edit', ['id' => $match->id, 'photo' => 1]);
    }

    private static function uploadedFile(mixed $data): ?UploadedFile
    {
        return $data instanceof UploadedFile ? $data : null;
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

        $response = new BinaryFileResponse($this->storage->path($scoresheet));
        $response->setPrivate();
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_INLINE,
            'spielbericht.' . pathinfo($scoresheet->fileName, PATHINFO_EXTENSION),
        );
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
