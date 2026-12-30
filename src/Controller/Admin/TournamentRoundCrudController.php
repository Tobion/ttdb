<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Tournament\TournamentDraw;
use App\Domain\Tournament\TournamentImpossible;
use App\Entity\Category;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use App\Entity\Venue;
use App\Form\Admin\CompetitionChoiceType;
use App\Form\Admin\TournamentRoundData;
use App\Form\Admin\TournamentRoundType;
use App\Query\TournamentDrawView;
use App\Repository\VenueRepository;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Override;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * Rounds of tournaments (SPEC §2.3) and the TK's draw per round and category: propose balanced groups,
 * move players, set evening, venue and group leader, publish.
 *
 * @extends DtoCrudController<TournamentRound, TournamentRoundData>
 */
final class TournamentRoundCrudController extends DtoCrudController
{
    public function __construct(
        private readonly TournamentDraw $draw,
        private readonly TournamentDrawView $view,
        private readonly VenueRepository $venues,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return TournamentRound::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('tournament_round.singular')
            ->setEntityLabelInPlural('tournament_round.plural')
            ->setDefaultSort(['competition' => 'DESC', 'number' => 'ASC']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('competitionLabel', 'tournament_round.competition')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(static fn(
                mixed $value,
                TournamentRound $round,
            ): string => CompetitionChoiceType::label($round->competition));
        yield IntegerField::new('number', 'tournament_round.number');
        yield TextField::new('name', 'tournament_round.name');
        yield DateField::new('weekFrom', 'tournament_round.week_from');
        yield DateField::new('weekTo', 'tournament_round.week_to');
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('competition', 'tournament_round.competition')->setFormTypeOption(
            'value_type_options.choice_label',
            CompetitionChoiceType::label(...),
        ));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $draw = Action::new(
            'draw',
            'tournament_round.draw',
            'fa fa-people-arrows',
        )->linkToRoute('admin_tournament_round_draw', static fn(TournamentRound $round): array => [
            'id' => $round->id->toRfc4122(),
        ]);

        return $actions->disable(Action::BATCH_DELETE)->add(Crud::PAGE_INDEX, $draw)->add(Crud::PAGE_EDIT, $draw);
    }

    /**
     * The draw of a round, per category (?category=…, default: the first).
     */
    #[AdminRoute('/{id}/draw', name: 'draw', options: ['methods' => ['GET']])]
    public function draw(#[MapEntity(id: 'id')] TournamentRound $round, Request $request): Response
    {
        $categories = $round->competition->categories->getValues();
        $category = $this->category($round, $request) ?? throw $this->createNotFoundException(
            'The tournament has no categories.',
        );

        return $this->render('admin/tournament_draw.html.twig', [
            'round' => $round,
            'categories' => $categories,
            'category' => $category,
            'venues' => $this->venues->findBy(['active' => true], ['name' => 'ASC']),
            'csrf_token_id' => self::CSRF_TOKEN_ID,
            'back_url' => $this->indexUrl(),
            ...$this->view->forRound($round, $category),
        ]);
    }

    /**
     * Draw steps of a category: propose, move, place, remove, delete a group, schedule, publish.
     */
    #[AdminRoute('/{id}/draw/{step}', name: 'draw_step', options: [
        'methods' => ['POST'],
        'requirements' => ['step' => 'propose|move|remove|delete|schedule|publish'],
    ])]
    public function drawStep(#[MapEntity(id: 'id')] TournamentRound $round, string $step, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $category = $this->category($round, $request) ?? throw $this->createNotFoundException('No such category.');

        try {
            match ($step) {
                'propose' => $this->draw->propose($round, $category),
                'move' => $this->draw->move($this->entry($request), $this->group($round, $request)),
                'remove' => $this->draw->removeFromRound($this->entry($request), $this->group($round, $request)),
                'delete' => $this->draw->deleteGroup($this->group($round, $request)),
                'schedule' => $this->schedule($round, $request),
                default => $this->draw->publish($round, $category),
            };
            $this->entityManager->flush();
            $this->addFlash('success', t('tournament_round.step_done_' . $step, domain: 'admin'));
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

        return $this->redirectToRoute('admin_tournament_round_draw', [
            'id' => $round->id->toRfc4122(),
            'category' => $category->id->toRfc4122(),
        ]);
    }

    #[Override]
    protected function formType(): string
    {
        return TournamentRoundType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        return new TournamentRoundData();
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return TournamentRoundData::fromEntity($entity);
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

    private function schedule(TournamentRound $round, Request $request): void
    {
        $group = $this->group($round, $request);
        $at = $request->request->getString('scheduled_at');
        $venueId = $request->request->getString('venue');
        $leaderId = $request->request->getString('leader');
        $venue = '' === $venueId ? null : $this->entityManager->find(Venue::class, $venueId);
        $leader = '' === $leaderId ? null : $this->entityManager->find(TournamentEntry::class, $leaderId);
        $this->draw->rename($group, $request->request->getString('name'));
        $this->draw->schedule($group, '' === $at ? null : new \DateTimeImmutable($at), $venue, $leader);
    }

    private function category(TournamentRound $round, Request $request): ?Category
    {
        $id = $request->query->has('category')
            ? $request->query->getString('category')
            : $request->request->getString('category');

        foreach ($round->competition->categories as $category) {
            if ('' === $id || $category->id->toRfc4122() === $id) {
                return $category;
            }
        }

        return null;
    }

    private function entry(Request $request): TournamentEntry
    {
        return (
            $this->entityManager->find(
                TournamentEntry::class,
                $request->request->getString('entry'),
            ) ?? throw $this->createNotFoundException('No such entry.')
        );
    }

    private function group(TournamentRound $round, Request $request): TournamentGroup
    {
        $group = $this->entityManager->find(TournamentGroup::class, $request->request->getString('group'));

        if (!$group instanceof TournamentGroup || $group->round !== $round) {
            throw $this->createNotFoundException('No such group of the round.');
        }

        return $group;
    }
}
