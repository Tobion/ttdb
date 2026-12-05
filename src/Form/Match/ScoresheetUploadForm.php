<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\TeamMatch;
use App\Security\Voter\MatchVoter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The scoresheet photo button of the match page – only for users who may enter or correct the report,
 * and only when the recognition is configured.
 */
final readonly class ScoresheetUploadForm
{
    public function __construct(
        private ScoresheetImport $import,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urlGenerator,
        private Security $security,
    ) {}

    public function forMatch(TeamMatch $match): ?FormInterface
    {
        $mayReport =
            $this->security->isGranted(MatchVoter::REPORT, $match)
            || $this->security->isGranted(MatchVoter::EDIT, $match);

        if (!$mayReport || !$this->import->isAvailable()) {
            return null;
        }

        return $this->formFactory->createNamed('scoresheet', ScoresheetUploadType::class, options: [
            'action' => $this->urlGenerator->generate('app_match_scoresheet', ['id' => $match->id]),
        ]);
    }
}
