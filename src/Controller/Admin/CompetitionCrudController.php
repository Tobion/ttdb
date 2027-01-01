<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Competition\CompetitionType;
use App\Domain\Tournament\CategoryAssigner;
use App\Domain\Tournament\TournamentImpossible;
use App\Domain\Tournament\TournamentRegistration;
use App\Entity\AppUser;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\TournamentEntry;
use App\Form\Admin\CompetitionData;
use App\Form\Admin\CompetitionType as CompetitionFormType;
use App\Query\TournamentEntriesView;
use App\Repository\SeasonRepository;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * @extends DtoCrudController<Competition, CompetitionData>
 */
final class CompetitionCrudController extends DtoCrudController
{
    public function __construct(
        private readonly SeasonRepository $seasons,
        private readonly TournamentEntriesView $entriesView,
        private readonly CategoryAssigner $assigner,
        private readonly TournamentRegistration $registration,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return Competition::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('competition.singular')
            ->setEntityLabelInPlural('competition.plural')
            ->setDefaultSort(['season' => 'DESC', 'type' => 'DESC'])
            ->setSearchFields(['name']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('season.label', 'competition.season')->setSortable(false);
        yield TextField::new('name', 'competition.name');
        yield TextField::new('shortName', 'competition.short_name');
        yield ChoiceField::new('type', 'competition.type')->setChoices([
            'competition.type_league' => CompetitionType::League,
            'competition.type_cup' => CompetitionType::Cup,
            'competition.type_tournament' => CompetitionType::Tournament,
        ]);
        yield DateField::new('firstHalfFrom', 'competition.first_half_from')->hideOnIndex();
        yield DateField::new('firstHalfTo', 'competition.first_half_to')->hideOnIndex();
        yield DateField::new('secondHalfFrom', 'competition.second_half_from')->hideOnIndex();
        yield DateField::new('secondHalfTo', 'competition.second_half_to')->hideOnIndex();
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(SeasonFilter::new('season', 'competition.season'));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $entries = Action::new(
            'entries',
            'tournament_entry.title',
            'fa fa-list-ol',
        )->linkToRoute('admin_competition_entries', static fn(Competition $competition): array => [
            'id' => $competition->id->toRfc4122(),
        ])->displayIf(static fn(Competition $competition): bool => CompetitionType::Tournament === $competition->type);

        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL)->add(Crud::PAGE_INDEX, $entries)->add(
            Crud::PAGE_DETAIL,
            $entries,
        )->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    /**
     * Entries of a tournament with their categories (SPEC §2.3).
     */
    #[AdminRoute('/{id}/entries', name: 'entries', options: ['methods' => ['GET']])]
    public function entries(#[MapEntity(id: 'id')] Competition $tournament): Response
    {
        if (CompetitionType::Tournament !== $tournament->type) {
            throw $this->createNotFoundException('Not a tournament.');
        }

        return $this->render('admin/tournament_entries.html.twig', [
            'tournament' => $tournament,
            'csrf_token_id' => self::CSRF_TOKEN_ID,
            'back_url' => $this->indexUrl(),
            ...$this->entriesView->forTournament($tournament),
        ]);
    }

    /**
     * Category steps: assign all by classification, move one by hand, reset one to automatic, withdraw.
     */
    #[AdminRoute('/{id}/entries/{step}', name: 'entries_step', options: [
        'methods' => ['POST'],
        'requirements' => ['step' => 'assign|move|reset|withdraw'],
    ])]
    public function entriesStep(
        #[MapEntity(id: 'id')]
        Competition $tournament,
        string $step,
        Request $request,
    ): Response {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $changed = 'assign' === $step ? $this->assigner->assignAll($tournament) : 1;

            match ($step) {
                'move' => $this->assigner->moveByHand(
                    $this->entry($tournament, $request),
                    $this->targetCategory($tournament, $request),
                ),
                'reset' => $this->assigner->resetToAutomatic($this->entry($tournament, $request)),
                'withdraw' => $this->registration->withdraw($this->entry($tournament, $request), $this->currentUser()),
                default => null,
            };
            $this->entityManager->flush();
            $this->addFlash('success', t(
                'tournament_entry.step_done_' . $step,
                ['%count%' => $changed],
                domain: 'admin',
            ));
        } catch (TournamentImpossible $exception) {
            $this->addFlash('danger', $this->translator->trans(
                'tournament_round.impossible',
                [
                    '%reason%' => $this->translator->trans(
                        'tournament.impossible_reason.' . $exception->reason,
                        domain: 'admin',
                    ),
                ],
                'admin',
            ));
        }

        return $this->redirectToRoute('admin_competition_entries', ['id' => $tournament->id->toRfc4122()]);
    }

    private function entry(Competition $tournament, Request $request): TournamentEntry
    {
        $entry = $this->entityManager->find(TournamentEntry::class, $request->request->getString('entry'));

        if (!$entry instanceof TournamentEntry || $entry->competition !== $tournament) {
            throw $this->createNotFoundException('No such entry of the tournament.');
        }

        return $entry;
    }

    private function targetCategory(Competition $tournament, Request $request): ?Category
    {
        $id = $request->request->getString('category');

        foreach ($tournament->categories as $category) {
            if ($category->id->toRfc4122() === $id) {
                return $category;
            }
        }

        return null;
    }

    private function currentUser(): ?AppUser
    {
        $user = $this->getUser();

        return $user instanceof AppUser ? $user : null;
    }

    #[Override]
    protected function formType(): string
    {
        return CompetitionFormType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        $data = new CompetitionData();
        $data->season = $this->seasons->findSoleCurrent();
        $data->type = CompetitionType::League;
        $data->name = 'Mannschaftsmeisterschaft';
        $data->shortName = 'Meisterschaft';

        return $data;
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return CompetitionData::fromEntity($entity);
    }

    #[Override]
    protected function createFromFormData(object $data): object
    {
        return $data->createEntity();
    }

    #[Override]
    protected function updateFromFormData(object $entity, object $data): void
    {
        $data->applyTo($entity);
    }
}
