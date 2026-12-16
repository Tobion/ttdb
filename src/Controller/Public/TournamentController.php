<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Domain\Competition\CompetitionType;
use App\Domain\Match\GameInputParser;
use App\Domain\Match\GameResult;
use App\Domain\Match\InvalidScore;
use App\Domain\Match\MatchFormat;
use App\Domain\Tournament\GroupGameOrder;
use App\Domain\Tournament\GroupResults;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\TournamentGroup;
use App\Form\Match\GameInputData;
use App\Form\Tournament\GroupResultData;
use App\Form\Tournament\GroupResultType;
use App\Query\TournamentView;
use App\Repository\TournamentGroupRepository;
use App\Security\Voter\TournamentGroupVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;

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
        private readonly TranslatorInterface $translator,
        private readonly TournamentGroupRepository $groups,
        private readonly GroupGameOrder $gameOrder,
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

        return $this->render('tournament/group.html.twig', [
            'group' => $group,
            'final' => $this->scoring->isFinal($group->round),
            ...$this->view->group($group),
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
        $this->denyAccessUnlessGranted(TournamentGroupVoter::REPORT, $group);
        $correct = $this->isGranted(TournamentGroupVoter::EDIT, $group);
        $this->groups->loadDetails($group);
        $data = GroupResultData::forGroup($group);
        $form = $this->createForm(GroupResultType::class, $data, ['group' => $group, 'correct' => $correct]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $results = $this->parse(
                $data,
                $form,
                $correct
                    ? []
                    : array_values(array_map(static fn($game): int => $game->number, $group->games->toArray())),
            );

            if (null !== $results) {
                GroupResults::record($group, $results, $correct ? $data->statuses : self::statuses($group));
                $this->entityManager->flush();
                $this->addFlash('success', t('tournament.results_saved'));

                return $this->redirectToRoute('app_tournament_group', ['id' => $group->id]);
            }
        }

        return $this->render(
            'tournament/group_edit.html.twig',
            ['group' => $group, 'form' => $form, 'order' => $this->gameOrder->of($group), 'correct' => $correct],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    /**
     * The entered games; empty rows are skipped (not entered yet), read-only ones too.
     *
     * @param list<int> $readOnly game numbers that may not be changed
     *
     * @return array<int, GameResult>|null null when a game has errors (added to the form)
     */
    private function parse(GroupResultData $data, FormInterface $form, array $readOnly): ?array
    {
        $results = [];
        $valid = true;

        foreach ($data->games as $number => $input) {
            if (in_array($number, $readOnly, strict: true) || self::isEmpty($input)) {
                continue;
            }

            try {
                $results[$number] = GameInputParser::parse(
                    $input->sets(),
                    $input->setScore,
                    $input->outcome,
                    MatchFormat::SETS_TO_WIN,
                );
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

    private static function isEmpty(GameInputData $input): bool
    {
        return (
            GameInputParser::OUTCOME_PLAYED === $input->outcome
            && '' === trim((string) $input->setScore)
            && [] === array_filter($input->sets(), static fn(?string $set): bool => '' !== trim((string) $set))
        );
    }

    /**
     * @return array<string, \App\Domain\Tournament\EntryStatus> unchanged statuses (only the TK changes them)
     */
    private static function statuses(TournamentGroup $group): array
    {
        $statuses = [];

        foreach ($group->entries as $membership) {
            $statuses[$membership->entry->id->toRfc4122()] = $membership->status;
        }

        return $statuses;
    }

    private function denyUnlessVisible(TournamentGroup $group): void
    {
        if (!$this->isGranted(TournamentGroupVoter::VIEW, $group)) {
            throw $this->createNotFoundException('The group is not published yet.');
        }
    }
}
