<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Scoresheet\ScoresheetReader;
use App\Entity\AppUser;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;
use App\Security\Voter\MatchVoter;
use App\Security\Voter\TournamentGroupVoter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use function Symfony\Component\Translation\t;

/**
 * The scoresheet photo button of the match and tournament group pages – only for users who may enter or
 * correct the results, and only when the recognition is configured.
 */
final readonly class ScoresheetUploadForm
{
    public function __construct(
        private ScoresheetReader $reader,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urlGenerator,
        private Security $security,
        #[Autowire(service: 'limiter.scoresheet_recognition')]
        private RateLimiterFactoryInterface $limiter,
    ) {}

    public function forMatch(TeamMatch $match): ?FormInterface
    {
        $mayReport =
            $this->security->isGranted(MatchVoter::REPORT, $match)
            || $this->security->isGranted(MatchVoter::AMEND, $match)
            || $this->security->isGranted(MatchVoter::EDIT, $match);

        return (
            $mayReport && $this->isAvailable()
                ? $this->create($this->urlGenerator->generate('app_match_scoresheet', ['id' => $match->id]))
                : null
        );
    }

    public function forGroup(TournamentGroup $group): ?FormInterface
    {
        // Live entry, a group without results, the 30 minutes after completing it, or the TK (SPEC §2.3).
        $mayReport =
            $this->security->isGranted(TournamentGroupVoter::REPORT, $group)
            || $this->security->isGranted(TournamentGroupVoter::AMEND, $group)
            || $this->security->isGranted(TournamentGroupVoter::EDIT, $group);

        return (
            $mayReport && $this->isAvailable()
                ? $this->create($this->urlGenerator->generate('app_tournament_group_photo', ['id' => $group->id]))
                : null
        );
    }

    public function isAvailable(): bool
    {
        return $this->reader->isAvailable();
    }

    /**
     * The submitted photo. Counts for the user's rate limit.
     *
     * @throws UploadRejected
     */
    public function receive(Request $request, AppUser $user): UploadedFile
    {
        $form = $this->create();
        $form->handleRequest($request);
        $photo = self::uploadedFile($form->get('photo')->getData());

        if (!$form->isSubmitted() || !$form->isValid() || null === $photo) {
            $messages = [];

            foreach ($form->getErrors(deep: true) as $error) {
                $messages[] = $error->getMessage();
            }

            throw new UploadRejected($messages);
        }

        if (!$this->limiter->create($user->id->toRfc4122())->consume()->isAccepted()) {
            throw new UploadRejected([t('scoresheet.rate_limited')]);
        }

        return $photo;
    }

    private function create(?string $action = null): FormInterface
    {
        return $this->formFactory->createNamed(
            'scoresheet',
            ScoresheetUploadType::class,
            options: null === $action ? [] : ['action' => $action],
        );
    }

    private static function uploadedFile(mixed $data): ?UploadedFile
    {
        return $data instanceof UploadedFile ? $data : null;
    }
}
