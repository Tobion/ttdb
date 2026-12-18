<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Match\GameResult;
use App\Domain\Match\InvalidScore;
use App\Domain\Scoresheet\PendingScoresheets;
use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\GroupEntryRules;
use App\Domain\Tournament\GroupResults;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\AppUser;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupScoresheet;
use App\Security\Voter\TournamentGroupVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Saves the results of a tournament group (SPEC §2.3) from the result form or directly from a photo of the sheet:
 * only the rows the user changed since loading the form (a row someone else changed meanwhile is a conflict);
 * outside live entry a user's save must leave the group complete; the save that completes it starts the user's
 * 30 minutes, the TK's saves are recorded as such. A photo the results were read from is kept with the group.
 */
final readonly class GroupResultEntry
{
    public function __construct(
        private FormFactoryInterface $formFactory,
        private TranslatorInterface $translator,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private Security $security,
        private PendingScoresheets $pendingScoresheets,
        private RequestStack $requestStack,
    ) {}

    public function form(TournamentGroup $group, GroupResultData $data): FormInterface
    {
        return $this->formFactory->create(GroupResultType::class, $data, [
            'group' => $group,
            'correct' => $this->security->isGranted(TournamentGroupVoter::EDIT, $group),
        ]);
    }

    /**
     * @param GroupScoresheetPrefillResult|null $photo the prefill the form came from: its photo is kept
     */
    public function save(
        TournamentGroup $group,
        GroupResultData $data,
        FormInterface $form,
        ?GroupScoresheetPrefillResult $photo,
    ): GroupResultSave {
        $current = GroupResultData::keys(GroupResultData::forGroup($group)->games);
        [$changed, $conflicts] = GroupResultChanges::changes($current, $data);

        if ([] !== $conflicts) {
            return GroupResultSave::failed($this->refreshed($group, $data, $changed, $conflicts));
        }

        $results = $this->parse($data, $changed, $form);

        if (null === $results) {
            return GroupResultSave::failed($form);
        }

        $correct = $this->security->isGranted(TournamentGroupVoter::EDIT, $group);

        if (!$correct && !$this->leavesValidState($group, $results, $form)) {
            return GroupResultSave::failed($form);
        }

        $completed = $this->record($group, $results, $correct ? $data->statuses : GroupResultChanges::statuses($group));

        if (null !== $photo) {
            $this->keepPhoto($group, $photo);
        }

        $this->entityManager->flush();

        return GroupResultSave::saved($completed);
    }

    /**
     * Saves the results read from a photo right away when nothing needs a check (SPEC §2.3): the user may enter
     * results (not the TK, who checks corrections), the group is not complete yet, no game is uncertain or
     * invalid, no warning, the photo agrees with every game already entered and completes the group.
     */
    public function saveFromPhoto(TournamentGroup $group, GroupScoresheetPrefillResult $prefill): bool
    {
        if (
            $this->security->isGranted(TournamentGroupVoter::EDIT, $group)
            || !$this->security->isGranted(TournamentGroupVoter::REPORT, $group)
            || TournamentScoring::isComplete($group)
            || [] !== $prefill->doubts
            || [] !== $prefill->warnings
        ) {
            return false;
        }

        $current = GroupResultData::keys(GroupResultData::forGroup($group)->games);
        $results = [];

        foreach ($prefill->games as $number => $input) {
            $key = $input->key();
            $entered = $current[$number] ?? '';

            if ('' === $key || $key === $entered) {
                continue;
            }

            $result = $input->result();

            // Never over a different result already entered, never an invalid game.
            if ('' !== $entered || null === $result) {
                return false;
            }

            $results[$number] = $result;
        }

        if ([] !== TournamentScoring::missing($group, GroupResultChanges::enteredAfter($current, $results))) {
            return false;
        }

        $this->record($group, $results, GroupResultChanges::statuses($group));
        $this->keepPhoto($group, $prefill);
        $this->entityManager->flush();

        return true;
    }

    /**
     * The form again with the current games, except the user's own changes; an error on the conflicting rows.
     *
     * @param list<int> $changed
     * @param list<int> $conflicts
     */
    private function refreshed(
        TournamentGroup $group,
        GroupResultData $data,
        array $changed,
        array $conflicts,
    ): FormInterface {
        $fresh = GroupResultData::forGroup($group);

        foreach ($changed as $number) {
            $fresh->games[$number] = $data->games[$number];
        }

        $fresh->statuses = $data->statuses;
        $form = $this->form($group, $fresh);

        foreach ($conflicts as $number) {
            $form->get('games')->get((string) $number)->addError(new FormError($this->translator->trans(
                'tournament.changed_meanwhile',
                [],
                'validators',
            )));
        }

        return $form;
    }

    /**
     * @param list<int> $changed
     *
     * @return array<int, ?GameResult>|null the changed games (null: emptied); null when a game has errors
     */
    private function parse(GroupResultData $data, array $changed, FormInterface $form): ?array
    {
        $results = [];
        $valid = true;

        foreach ($changed as $number) {
            $input = $data->games[$number];

            if ($input->isEmpty()) {
                $results[$number] = null;

                continue;
            }

            try {
                $results[$number] = $input->parse();
            } catch (InvalidScore $exception) {
                $valid = false;
                $form->get('games')->get((string) $number)->addError(new FormError($this->translator->trans(
                    $exception->messageKey,
                    $exception->parameters,
                    'validators',
                )));
            }
        }

        return $valid ? $results : null;
    }

    /**
     * Outside live entry a user's save must leave the group complete (the whole group at once, or a change in the
     * 30 minutes after completing it).
     *
     * @param array<int, ?GameResult> $results
     */
    private function leavesValidState(TournamentGroup $group, array $results, FormInterface $form): bool
    {
        if (GroupEntryRules::isLive($group, $this->clock->now())) {
            return true;
        }

        $current = GroupResultData::keys(GroupResultData::forGroup($group)->games);
        $missing = TournamentScoring::missing($group, GroupResultChanges::enteredAfter($current, $results));

        if ([] === $missing) {
            return true;
        }

        $form->addError(new FormError($this->translator->trans(
            'tournament.complete_required',
            ['%count%' => count($missing)],
            'validators',
        )));

        return false;
    }

    /**
     * Stores the changes; the TK's save is recorded as a TK change, a user's save that completes the group as its
     * entry (the start of their 30 minutes).
     *
     * @param array<int, ?GameResult> $results
     * @param array<string, EntryStatus> $statuses
     *
     * @return bool this save completed the group
     */
    private function record(TournamentGroup $group, array $results, array $statuses): bool
    {
        $wasComplete = TournamentScoring::isComplete($group);
        GroupResults::record($group, $results, $statuses);
        $completed = !$wasComplete && TournamentScoring::isComplete($group);
        $user = $this->user();

        if ($this->security->isGranted(TournamentGroupVoter::EDIT, $group)) {
            $group->markChangedByAdmin($user, $this->clock->now());

            return $completed;
        }

        if ($completed && null !== $user) {
            $group->markEntered($user, $this->clock->now());
        }

        return $completed;
    }

    private function keepPhoto(TournamentGroup $group, GroupScoresheetPrefillResult $prefill): void
    {
        $photo = $this->pendingScoresheets->complete($this->requestStack->getSession(), $group->id, $prefill);

        if (null !== $photo) {
            $this->entityManager->persist(
                new TournamentGroupScoresheet($group, $photo, $this->user(), $this->clock->now()),
            );
        }
    }

    private function user(): ?AppUser
    {
        $user = $this->security->getUser();

        return $user instanceof AppUser ? $user : null;
    }
}
