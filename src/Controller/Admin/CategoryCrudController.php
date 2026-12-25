<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Competition\CompetitionType;
use App\Domain\Cup\CupBracket;
use App\Domain\Cup\CupDraw;
use App\Domain\Cup\CupDrawImpossible;
use App\Domain\MatchDate\PairingAnnouncement;
use App\Entity\Category;
use App\Entity\TeamMatch;
use App\Form\Admin\CategoryData;
use App\Form\Admin\CategoryType;
use App\Form\Admin\CompetitionChoiceType;
use App\Form\Admin\CupDrawType;
use App\Form\Admin\CupRoundDeadlinesType;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Override;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Form;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * Strength categories (league A, B, …; cup A, B).
 *
 * @extends DtoCrudController<Category, CategoryData>
 */
final class CategoryCrudController extends DtoCrudController
{
    public function __construct(
        private readonly CupDraw $draw,
        private readonly CupBracket $bracket,
        private readonly PairingAnnouncement $pairings,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('category.singular')
            ->setEntityLabelInPlural('category.plural')
            ->setDefaultSort(['competition' => 'DESC', 'sort' => 'ASC'])
            ->setSearchFields(['name']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('competitionLabel', 'category.competition')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(static fn(
                mixed $value,
                Category $category,
            ): string => CompetitionChoiceType::label($category->competition));
        yield TextField::new('name', 'category.name');
        yield IntegerField::new('sort', 'category.sort');
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('competition', 'category.competition')->setFormTypeOption(
            'value_type_options.choice_label',
            CompetitionChoiceType::label(...),
        ));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $draw = Action::new(
            'cupDraw',
            'cup.draw',
            'fa fa-sitemap',
        )->linkToRoute('admin_category_cup_draw', static fn(Category $category): array => [
            'id' => $category->id->toRfc4122(),
        ])->displayIf(static fn(Category $category): bool => CompetitionType::Cup === $category->competition->type);

        return $actions->disable(Action::DELETE, Action::BATCH_DELETE)->add(Crud::PAGE_INDEX, $draw)->add(
            Crud::PAGE_EDIT,
            $draw,
        );
    }

    /**
     * The cup draw of a category (SPEC §2.4): seeds, draft bracket, publication, round deadlines.
     */
    #[AdminRoute('/{id}/cup-draw', name: 'cup_draw', options: ['methods' => ['GET', 'POST']])]
    public function cupDraw(#[MapEntity(id: 'id')] Category $category, Request $request): Response
    {
        if (CompetitionType::Cup !== $category->competition->type) {
            throw $this->createNotFoundException('Not a cup category.');
        }

        $seeded = $this->bracket->seeded($category);
        $seeds = [];

        foreach ($seeded as $team) {
            $seeds[$team->id->toRfc4122()] = $team->seed;
        }

        $form = $this->createForm(CupDrawType::class, $seeds, [
            'teams' => $seeded,
            'csrf_token_id' => self::CSRF_TOKEN_ID,
            'disabled' => $category->isBracketPublished(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->applyDrawStep($category, $form);

                return $this->redirect($this->drawUrl($category));
            } catch (CupDrawImpossible $exception) {
                $form->addError(new FormError($this->translator->trans(
                    'cup.draw_impossible',
                    [
                        '%reason%' => $this->translator->trans(
                            'cup.impossible_reason.' . $exception->reason,
                            domain: 'admin',
                        ),
                    ],
                    'admin',
                )));
            }
        }

        $rounds = $this->bracket->rounds($category);
        $deadlines = [] === $rounds ? null : $this->deadlinesForm($category, $rounds);
        $deadlines?->handleRequest($request);

        if (true === $deadlines?->isSubmitted() && $deadlines->isValid()) {
            $this->saveDeadlines($category, $deadlines);

            return $this->redirect($this->drawUrl($category));
        }

        $rejected = $form->isSubmitted() || true === $deadlines?->isSubmitted();

        return $this->render(
            'admin/cup_draw.html.twig',
            [
                'category' => $category,
                'form' => $form,
                'teams' => $seeded,
                'list' => $this->draw->seedingList($category),
                'rounds' => $rounds,
                'deadlines' => $deadlines,
                'csrf_token_id' => self::CSRF_TOKEN_ID,
                'back_url' => $this->indexUrl(),
            ],
            new Response(status: $rejected ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    #[AdminRoute('/{id}/cup-draw/swap/{match}', name: 'cup_draw_swap', options: [
        'methods' => ['POST'],
        'requirements' => ['match' => Requirement::UUID],
    ])]
    public function swapHomeAway(
        #[MapEntity(id: 'id')]
        Category $category,
        #[MapEntity(id: 'match')]
        TeamMatch $match,
        Request $request,
    ): Response {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        if ($match->category !== $category || $category->isBracketPublished()) {
            throw $this->createNotFoundException('Not a match of this draft bracket.');
        }

        $this->draw->swapHomeAway($match);
        $this->entityManager->flush();

        return $this->redirect($this->drawUrl($category));
    }

    /**
     * The clicked step; seeds in the form data by team id. Saving seeds also precedes "build".
     */
    private function applyDrawStep(Category $category, FormInterface $form): void
    {
        $clicked = $form instanceof Form ? $form->getClickedButton() : null;
        $step = $clicked instanceof FormInterface ? $clicked->getName() : 'saveSeeds';

        match ($step) {
            'seedByPoints' => $this->draw->seedByPoints($category),
            'publish' => $this->draw->publish($category),
            default => $this->draw->changeSeeds($category, self::seeds($form)),
        };

        $this->entityManager->flush();

        if ('build' === $step) {
            $this->draw->build($category);
        }

        if ('publish' === $step) {
            $this->pairings->bracketPublished($category);
        }

        $this->addFlash('success', t('cup.step_done_' . $step, domain: 'admin'));
    }

    /**
     * Also after the publication: the TK may set or move the deadlines at any time.
     *
     * @param list<array{number: int, name: TranslatableMessage, ...}> $rounds
     */
    private function deadlinesForm(Category $category, array $rounds): FormInterface
    {
        $names = [];
        $data = [];

        foreach ($rounds as $round) {
            $names[$round['number']] = $round['name'];
            $data[CupRoundDeadlinesType::field($round['number'])] = $category->roundDeadline($round['number']);
        }

        return $this->createForm(CupRoundDeadlinesType::class, $data, [
            'rounds' => $names,
            'season' => $category->competition->season,
            'csrf_token_id' => self::CSRF_TOKEN_ID,
        ]);
    }

    private function saveDeadlines(Category $category, FormInterface $form): void
    {
        $number = 1;

        while ($form->has(CupRoundDeadlinesType::field($number))) {
            /** @var ?\DateTimeImmutable $playBy */
            $playBy = $form->get(CupRoundDeadlinesType::field($number))->getData();
            $category->changeRoundDeadline($number, $playBy);
            ++$number;
        }

        $this->entityManager->flush();
        $this->addFlash('success', t('cup.deadlines_saved', domain: 'admin'));
    }

    /**
     * @return array<string, ?int>
     */
    private static function seeds(FormInterface $form): array
    {
        $seeds = [];

        // Buttons are children too: their (null) entries match no team.
        foreach ($form as $name => $child) {
            $seeds[$name] = is_int($child->getData()) ? (int) $child->getData() : null;
        }

        return $seeds;
    }

    private function drawUrl(Category $category): string
    {
        return $this->generateUrl('admin_category_cup_draw', ['id' => $category->id->toRfc4122()]);
    }

    #[Override]
    protected function formType(): string
    {
        return CategoryType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        return new CategoryData();
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return CategoryData::fromEntity($entity);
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
