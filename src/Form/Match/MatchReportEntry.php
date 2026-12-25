<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Match\MatchReporter;
use App\Domain\Match\Side;
use App\Domain\MatchDate\PairingAnnouncement;
use App\Domain\ResultNotification\ResultNotifier;
use App\Domain\Scoresheet\PendingScoresheets;
use App\Entity\AppUser;
use App\Entity\MatchScoresheet;
use App\Entity\Player;
use App\Entity\TeamMatch;
use App\Security\Voter\MatchVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Saves a match report from the report form – or directly from a scoresheet photo whose reading is
 * certain (SPEC §2.2.4) – as the first entry, a change by the user who entered it (within 30 minutes) or
 * a TK correction (SPEC §2.2.3). The first entry is announced to the teams by e-mail, a cup pairing it decides too.
 * A photo the report was read from is attached to the match.
 */
final readonly class MatchReportEntry
{
    public function __construct(
        private MatchReportMapper $mapper,
        private MatchReporter $reporter,
        private MatchPlayerChoices $playerChoices,
        private FormFactoryInterface $formFactory,
        private ValidatorInterface $validator,
        private PendingScoresheets $pendingScoresheets,
        private ResultNotifier $notifier,
        private PairingAnnouncement $pairings,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private Security $security,
        private RequestStack $requestStack,
    ) {}

    /**
     * @param array<string, array<string, array{player: Player, label: string, group: string}>> $players {@see MatchPlayerChoices::forMatch()}
     */
    public function form(TeamMatch $match, MatchReportData $data, array $players): FormInterface
    {
        return $this->formFactory->createNamed('match_report', MatchReportType::class, $data, [
            'format' => $match->competition->format,
            'home_players' => $this->playerChoices->choices($players[Side::Home->value]),
            'away_players' => $this->playerChoices->choices($players[Side::Away->value]),
        ]);
    }

    /**
     * Saves the submitted and valid report form; null if the report has errors (added to the form).
     *
     * @param array<string, array<string, array{player: Player, label: string, group: string}>> $players
     * @param ScoresheetPrefillResult|null $photo the prefill the form came from: its photo is attached
     *
     * @return bool|null false if a cup winner couldn't be moved on (the next match already has a result)
     */
    public function save(
        TeamMatch $match,
        MatchReportData $data,
        FormInterface $form,
        array $players,
        ?ScoresheetPrefillResult $photo,
    ): ?bool {
        $user = $this->user();
        $report = $this->mapper->toReport($match, $data, $form, $players);

        if (null === $report) {
            return null;
        }

        $firstEntry = !$match->hasResult();
        $bracketUpdated = match (true) {
            $firstEntry => $this->reporter->enter($match, $report, $user),
            $this->security->isGranted(MatchVoter::EDIT, $match) => $this->reporter->correct($match, $report, $user),
            null !== $user => $this->reporter->amend($match, $report, $user),
            default => throw new \LogicException('Only the TK or the user who entered it can change a report.'),
        };

        $this->entityManager->flush();

        if (null !== $photo) {
            $this->attachPhoto($match, $photo, $user);
        }

        if ($firstEntry) {
            $this->notifier->matchEntered($match, $user);
        }

        $this->pairings->resultChanged($match);

        return $bracketUpdated;
    }

    /**
     * Enters the report read from a photo right away when nothing needs a check (SPEC §2.2.4): the match has
     * no result yet, no field is uncertain, no warning (header, totals), no "Unbekannter Spieler", and the
     * report passes the form's validation. The user can still change it within 30 minutes.
     *
     * @param array<string, array<string, array{player: Player, label: string, group: string}>> $players
     *
     * @return bool|null null if not saved (the prefilled form is shown); false if a cup winner couldn't be
     *                   moved on
     */
    public function saveFromPhoto(TeamMatch $match, ScoresheetPrefillResult $prefill, array $players): ?bool
    {
        $data = $prefill->data;
        $choices = [...$data->lineup, ...$data->doubles];

        if (
            $match->hasResult()
            || [] !== $prefill->uncertain
            || [] !== $prefill->warnings
            || in_array(MatchReportData::UNKNOWN_PLAYER, $choices, strict: true)
            || in_array(null, $choices, strict: true)
            || $this->validator->validate($data)->count() > 0
        ) {
            return null;
        }

        return $this->save($match, $data, $this->form($match, $data, $players), $players, $prefill);
    }

    private function user(): ?AppUser
    {
        $user = $this->security->getUser();

        return $user instanceof AppUser ? $user : null;
    }

    private function attachPhoto(TeamMatch $match, ScoresheetPrefillResult $prefill, ?AppUser $user): void
    {
        $photo = $this->pendingScoresheets->complete($this->requestStack->getSession(), $match->id, $prefill);

        if (null !== $photo) {
            $this->entityManager->persist(new MatchScoresheet($match, $photo, $user, $this->clock->now()));
            $this->entityManager->flush();
        }
    }
}
