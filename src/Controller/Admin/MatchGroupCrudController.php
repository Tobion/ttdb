<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Schedule\GroupSchedule;
use App\Domain\Schedule\GroupSeeding;
use App\Domain\Schedule\ScheduleImpossible;
use App\Domain\Schedule\ScheduleReview;
use App\Domain\Standings\RuleSet;
use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Form\Admin\CompetitionChoiceType;
use App\Form\Admin\GroupScheduleType;
use App\Form\Admin\MatchGroupData;
use App\Form\Admin\MatchGroupType;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\Form;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;

use function Symfony\Component\Translation\t;

/**
 * Groups of the league categories with their rule set (SPEC §2.2).
 *
 * @extends DtoCrudController<MatchGroup, MatchGroupData>
 */
final class MatchGroupCrudController extends DtoCrudController
{
    public function __construct(
        private readonly GroupSeeding $seeding,
        private readonly GroupSchedule $schedule,
        private readonly ScheduleReview $review,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return MatchGroup::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('group.singular')
            ->setEntityLabelInPlural('group.plural')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('competitionLabel', 'group.competition')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(static fn(
                mixed $value,
                MatchGroup $group,
            ): string => CompetitionChoiceType::label($group->category->competition));
        yield TextField::new('category.name', 'group.category')->setSortable(false);
        yield TextField::new('name', 'group.name');
        yield ChoiceField::new('ruleSet', 'group.rule_set')->setChoices([
            'group.rule_set_firmensport' => RuleSet::Firmensport,
            'group.rule_set_stt' => RuleSet::Stt,
        ]);
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(GroupCompetitionFilter::new('competition', 'group.competition'));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $schedule = Action::new(
            'schedule',
            'schedule.title',
            'fa fa-calendar-days',
        )->linkToRoute('admin_match_group_schedule', static fn(MatchGroup $group): array => [
            'id' => $group->id->toRfc4122(),
        ]);

        $publicPage = Action::new(
            'publicPage',
            'action.public_page',
            'fa fa-arrow-up-right-from-square',
        )->linkToUrl(fn(MatchGroup $group): string => $this->generateUrl('app_group_show', [
            'id' => $group->id->toRfc4122(),
        ]))->setHtmlAttributes(['target' => '_blank', 'rel' => 'noopener']);

        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, $schedule)
            ->add(Crud::PAGE_EDIT, $schedule)
            ->add(Crud::PAGE_INDEX, $publicPage)
            ->add(Crud::PAGE_EDIT, $publicPage);
    }

    /**
     * The group's schedule (SPEC §4 item 4): seeds, generated draft with its conflicts, publication.
     */
    #[AdminRoute('/{id}/schedule', name: 'schedule', options: ['methods' => ['GET', 'POST']])]
    public function schedule(#[MapEntity(id: 'id')] MatchGroup $group, Request $request): Response
    {
        $list = $this->seeding->list($group);
        $teams = array_map(static fn(array $entry): Team => $entry['team'], $list);
        $seeds = [];

        foreach ($teams as $team) {
            $seeds[$team->id->toRfc4122()] = $team->seed;
        }

        $form = $this->createForm(GroupScheduleType::class, $seeds, [
            'teams' => $teams,
            'csrf_token_id' => self::CSRF_TOKEN_ID,
            'disabled' => $group->isSchedulePublished(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->applyScheduleStep($group, $form);

                return $this->redirect($this->scheduleUrl($group));
            } catch (ScheduleImpossible $exception) {
                $form->addError(new FormError($this->translator->trans(
                    'schedule.impossible',
                    [
                        '%reason%' => $this->translator->trans(
                            'schedule.impossible_reason.' . $exception->reason,
                            domain: 'admin',
                        ),
                    ],
                    'admin',
                )));
            }
        }

        return $this->render(
            'admin/group_schedule.html.twig',
            [
                'group' => $group,
                'form' => $form,
                'list' => $list,
                'review' => $this->review->review($group),
                'csrf_token_id' => self::CSRF_TOKEN_ID,
                'back_url' => $this->indexUrl(),
            ],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    #[AdminRoute('/{id}/schedule/swap/{match}', name: 'schedule_swap', options: [
        'methods' => ['POST'],
        'requirements' => ['match' => Requirement::UUID],
    ])]
    public function swapHomeAndAway(
        #[MapEntity(id: 'id')]
        MatchGroup $group,
        #[MapEntity(id: 'match')]
        TeamMatch $match,
        Request $request,
    ): Response {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        if ($match->group !== $group || $group->isSchedulePublished()) {
            throw $this->createNotFoundException('Not a match of this draft schedule.');
        }

        $this->schedule->swapHomeAndAway($match);
        $this->entityManager->flush();

        return $this->redirect($this->scheduleUrl($group) . '#match-' . $match->id->toRfc4122());
    }

    /**
     * The clicked step; seeds in the form data by team id. Saving the seeds also precedes "generate".
     */
    private function applyScheduleStep(MatchGroup $group, FormInterface $form): void
    {
        $clicked = $form instanceof Form ? $form->getClickedButton() : null;
        $step = $clicked instanceof FormInterface ? $clicked->getName() : 'saveSeeds';

        match ($step) {
            'seedByPoints' => $this->seeding->seedByPoints($group),
            'publish' => $this->schedule->publish($group),
            default => $this->seeding->changeSeeds($group, self::seeds($form)),
        };

        $this->entityManager->flush();

        if ('generate' === $step) {
            $this->schedule->generate($group);
        }

        $this->addFlash('success', t('schedule.step_done_' . $step, domain: 'admin'));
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

    private function scheduleUrl(MatchGroup $group): string
    {
        return $this->generateUrl('admin_match_group_schedule', ['id' => $group->id->toRfc4122()]);
    }

    #[Override]
    protected function formType(): string
    {
        return MatchGroupType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        return new MatchGroupData();
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return MatchGroupData::fromEntity($entity);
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
