<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Competition\CompetitionType;
use App\Domain\ResultNotification\ResultNotifier;
use App\Domain\Scoresheet\PendingScoresheets;
use App\Domain\Tournament\GroupEntryRules;
use App\Domain\Tournament\GroupGameOrder;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\AppUser;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupScoresheet;
use App\Form\Match\ScoresheetUploadForm;
use App\Form\Tournament\GroupAdminChanges;
use App\Form\Tournament\GroupAdminData;
use App\Form\Tournament\GroupAdminType;
use App\Form\Tournament\GroupResultData;
use App\Form\Tournament\GroupResultEntry;
use App\Form\Tournament\GroupScoresheetPrefillResult;
use App\Query\TournamentView;
use App\Repository\TournamentGroupRepository;
use App\Security\Voter\TournamentGroupVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/**
 * Tournament pages (SPEC §2.3): overview, a page per category (groups, ranking, final), group page,
 * result entry.
 */
final class TournamentController extends AbstractController
{
    public function __construct(
        private readonly TournamentView $view,
        private readonly TournamentScoring $scoring,
        private readonly EntityManagerInterface $entityManager,
        private readonly TournamentGroupRepository $groups,
        private readonly GroupGameOrder $gameOrder,
        private readonly ScoresheetUploadForm $uploadForm,
        private readonly ResultNotifier $notifier,
        private readonly PendingScoresheets $pendingScoresheets,
        private readonly ClockInterface $clock,
        private readonly GroupResultEntry $resultEntry,
        private readonly GroupAdminChanges $adminChanges,
    ) {}

    #[Route(
        '/tournament/{id}',
        name: 'app_tournament_show',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
    )]
    public function show(#[MapEntity(id: 'id')] Competition $tournament): Response
    {
        if (CompetitionType::Tournament !== $tournament->type) {
            throw $this->createNotFoundException('Not a tournament.');
        }

        return $this->render('tournament/show.html.twig', [
            'tournament' => $tournament,
            ...$this->view->overview($tournament),
        ]);
    }

    #[Route(
        '/tournament/{id}/category/{category}',
        name: 'app_tournament_category',
        requirements: ['id' => Requirement::UUID, 'category' => Requirement::UUID],
        methods: ['GET'],
    )]
    public function category(
        #[MapEntity(id: 'id')]
        Competition $tournament,
        #[MapEntity(id: 'category')]
        Category $category,
    ): Response {
        if (CompetitionType::Tournament !== $tournament->type || !$category->competition->id->equals($tournament->id)) {
            throw $this->createNotFoundException('No such category of the tournament.');
        }

        return $this->render('tournament/category.html.twig', [
            'tournament' => $tournament,
            'category' => $category,
            ...$this->view->category($tournament, $category),
        ]);
    }

    #[Route(
        '/tournament-group/{id}',
        name: 'app_tournament_group',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
    )]
    public function group(#[MapEntity(id: 'id')] TournamentGroup $group): Response
    {
        $this->denyUnlessVisible($group);
        $view = $this->view->group($group);

        return $this->render('tournament/group.html.twig', [
            'group' => $group,
            'final' => $this->scoring->isFinal($group->round),
            'scoresheet_form' => $this->uploadForm->forGroup($group),
            'entry_deadline' => GroupEntryRules::deadline($group),
            // Photos of the filled-in sheet: handwriting, for logged-in users only (SPEC §2.2.4)
            'scoresheets' => $this->isGranted('ROLE_USER')
                ? $this->entityManager->getRepository(TournamentGroupScoresheet::class)->findBy([
                    'tournamentGroup' => $group,
                ], ['uploadedAt' => 'DESC'])
                : [],
            ...$view,
        ]);
    }

    #[Route(
        '/tournament-group/{id}/edit',
        name: 'app_tournament_group_edit',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET', 'POST'],
    )]
    public function edit(#[MapEntity(id: 'id')] TournamentGroup $group, Request $request): Response
    {
        $this->denyUnlessVisible($group);
        $this->groups->loadDetails($group);
        $correct = $this->isGranted(TournamentGroupVoter::EDIT, $group);
        if (!$correct && !$this->isGranted(TournamentGroupVoter::REPORT, $group)) {
            return $this->denyChange($group, $request);
        }

        $data = GroupResultData::forGroup($group);
        // After the upload of a photo (TournamentGroupPhotoController): the prefilled form, until saved
        $pending = $this->pendingScoresheets->find(
            $request->getSession(),
            $group->id,
            GroupScoresheetPrefillResult::class,
            $this->user(),
        );
        $prefill = $request->query->has('photo') ? $pending : null;
        $kept = $correct ? [] : self::entered($group);
        $prefill?->applyTo($data, $kept);
        $form = $this->resultEntry->form($group, $data);
        $form->handleRequest($request);
        // The TK section (evening, venue, leader, statuses): its own form and button, as for league matches
        $adminData = GroupAdminData::fromGroup($group);
        $adminForm = $correct ? $this->adminForm($group, $adminData)->handleRequest($request) : null;

        if (true === $adminForm?->isSubmitted() && $adminForm->isValid()) {
            return $this->saveAdminChanges($group, $adminData);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $save = $this->resultEntry->save($group, $data, $form, $pending);

            if ($save->saved) {
                $this->resultsSaved($correct ? null : GroupEntryRules::deadline($group));

                return $this->redirectToRoute('app_tournament_group', ['id' => $group->id]);
            }

            $form = $save->form ?? $form;
        }

        return $this->render(
            'tournament/group_edit.html.twig',
            [
                'group' => $group,
                'form' => $form,
                'admin_form' => $adminForm,
                'passes' => $this->gameOrder->passes($group),
                'correct' => $correct,
                'help' => $this->help($group, $correct),
                'prefill' => $prefill,
                'kept' => null === $prefill ? [] : $kept,
            ],
            // Also after a conflict, shown with a refreshed (not submitted) form.
            new Response(status: $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    /**
     * The games already entered: a photo doesn't overwrite them, unless the TK corrects.
     *
     * @return list<int> game numbers
     */
    private static function entered(TournamentGroup $group): array
    {
        return array_values(array_map(static fn($game): int => $game->number, $group->games->toArray()));
    }

    private function adminForm(TournamentGroup $group, GroupAdminData $data): FormInterface
    {
        return $this->createForm(GroupAdminType::class, $data, [
            'group' => $group,
            'venues' => $this->adminChanges->venues($group),
        ]);
    }

    private function saveAdminChanges(TournamentGroup $group, GroupAdminData $data): Response
    {
        $completed = $this->adminChanges->apply($group, $data, $this->user());
        $this->entityManager->flush();

        if ($completed) {
            $this->notifier->groupCompleted($group, $this->user());
        }

        $this->addFlash('success', t('tournament.admin_saved'));

        return $this->redirectToRoute('app_tournament_group', ['id' => $group->id]);
    }

    /**
     * Until when the user may enter and change the results (SPEC §2.3).
     */
    private function help(TournamentGroup $group, bool $correct): TranslatableMessage
    {
        // Nothing entered yet: until 24 hours after the date at least.
        $until = GroupEntryRules::deadline($group) ?? $group->liveUntil();

        return match (true) {
            $correct => t('tournament.edit_help_tk'),
            TournamentScoring::isComplete($group) => t('tournament.edit_help_complete', [
                '%until%' => $until?->format('d.m.Y H:i'),
            ]),
            null !== $until && $until > $this->clock->now() => t('tournament.edit_help_until', [
                '%until%' => $until->format('d.m.Y H:i'),
            ]),
            default => t('tournament.edit_help_late'),
        };
    }

    /**
     * The flash after saving: until when users may still change the results (not for the TK).
     */
    private function resultsSaved(?\DateTimeImmutable $until): void
    {
        $this->addFlash(
            'success',
            null === $until
                ? t('tournament.results_saved')
                : t('tournament.results_saved_until', ['%until%' => $until->format('d.m.Y H:i')]),
        );
    }

    /**
     * A save after the group closed (e.g. a form opened before): a message instead of an error page – the input is
     * lost, the TK corrects. Without a submitted form: may not change the results.
     */
    private function denyChange(TournamentGroup $group, Request $request): Response
    {
        $open = $this->isGranted(TournamentGroupVoter::REPORT_OPEN, $group);

        // Signed in from the hint on the group page, but not a player of the group: back to the group
        if ($open && null !== $this->user() && $request->isMethod('GET')) {
            return $this->redirectToRoute('app_tournament_group', ['id' => $group->id]);
        }

        if ($open || !$request->isMethod('POST') || null === $this->user()) {
            throw $this->createAccessDeniedException('The user may not enter or change these results.');
        }

        $this->addFlash('error', t('tournament.entry_closed'));

        return $this->redirectToRoute('app_tournament_group', ['id' => $group->id]);
    }

    private function user(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
    }

    private function denyUnlessVisible(TournamentGroup $group): void
    {
        if (!$this->isGranted(TournamentGroupVoter::VIEW, $group)) {
            throw $this->createNotFoundException('The group is not published yet.');
        }
    }
}
