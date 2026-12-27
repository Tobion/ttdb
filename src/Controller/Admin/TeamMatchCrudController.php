<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Cup\CupMatchNames;
use App\Domain\Match\MatchScheduler;
use App\Domain\Match\Side;
use App\Entity\TeamMatch;
use App\Form\Admin\CompetitionChoiceType;
use App\Form\Admin\PairingData;
use App\Form\Admin\PairingType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * League pairings (TK): create matches by hand until the schedule generator exists (M6), change date,
 * time and venue (recorded as schedule history), delete matches without result. Results are entered
 * and corrected on the match page. Filters for unknown players, scoresheet photos and missing results.
 *
 * @extends DtoCrudController<TeamMatch, PairingData>
 */
final class TeamMatchCrudController extends DtoCrudController
{
    public function __construct(
        private readonly MatchScheduler $scheduler,
        private readonly ClockInterface $clock,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly CupMatchNames $cupMatchNames,
        private readonly TranslatorInterface $translator,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return TeamMatch::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('pairing.singular')
            ->setEntityLabelInPlural('pairing.plural')
            ->setDefaultSort(['scheduledAt' => 'ASC'])
            ->setDefaultRowAction('report')
            ->setHelp(Crud::PAGE_INDEX, 'pairing.index_help');
    }

    /**
     * The list's associations in one query instead of one per row.
     */
    #[\Override]
    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters,
    ): QueryBuilder {
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->leftJoin('entity.group', 'eagerGroup')
            ->leftJoin('entity.category', 'eagerCategory')
            ->leftJoin('entity.homeTeam', 'eagerHome')
            ->leftJoin('eagerHome.club', 'eagerHomeClub')
            ->leftJoin('entity.awayTeam', 'eagerAway')
            ->leftJoin('eagerAway.club', 'eagerAwayClub')
            ->addSelect('eagerGroup', 'eagerCategory', 'eagerHome', 'eagerHomeClub', 'eagerAway', 'eagerAwayClub');
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield DateTimeField::new('scheduledAt', 'pairing.scheduled_at');
        yield TextField::new('groupLabel', 'pairing.group_or_round')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(fn(mixed $value, TeamMatch $match): string => $this->groupOrRound($match));
        yield TextField::new('homeTeamLabel', 'pairing.home_team')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(fn(mixed $value, TeamMatch $match): string => $this->teamLabel($match, Side::Home));
        yield TextField::new('awayTeamLabel', 'pairing.away_team')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(fn(mixed $value, TeamMatch $match): string => $this->teamLabel($match, Side::Away));
        yield TextField::new('resultLabel', 'pairing.result')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(static fn(mixed $value, TeamMatch $match): string => $match->hasResult()
                ? sprintf('%d:%d', $match->homeGames ?? 0, $match->awayGames ?? 0)
                : '–');
        yield TextField::new('venue.name', 'pairing.venue')->setSortable(false)->hideOnIndex();
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('competition', 'pairing.competition')->setFormTypeOption(
                'value_type_options.choice_label',
                CompetitionChoiceType::label(...),
            ))
            ->add(EntityFilter::new('group', 'pairing.group')->setFormTypeOption(
                'value_type_options.choice_label',
                'name',
            ))
            ->add(MatchTeamFilter::new('team', 'pairing.team'))
            ->add(DateTimeFilter::new('scheduledAt', 'pairing.scheduled_at'))
            ->add(MatchConditionFilter::new(
                'awaitingResult',
                'pairing.filter_awaiting_result',
                MatchCondition::AwaitingResult,
                $this->clock->now(),
            ))
            ->add(MatchConditionFilter::new(
                'unknownPlayers',
                'pairing.filter_unknown_players',
                MatchCondition::UnknownPlayers,
                $this->clock->now(),
            ))
            ->add(MatchConditionFilter::new(
                'scoresheet',
                'pairing.filter_scoresheet',
                MatchCondition::Scoresheet,
                $this->clock->now(),
            ));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $report = Action::new(
            'report',
            'pairing.report',
            'fa fa-file-lines',
        )->linkToUrl(fn(TeamMatch $match): string => $this->generateUrl('app_match_show', [
            'id' => $match->id->toRfc4122(),
        ]));

        $manage = Action::new(
            'manage',
            'pairing.manage',
            'fa fa-pen',
        )->linkToUrl(fn(TeamMatch $match): string => $this->generateUrl('app_match_manage', [
            'id' => $match->id->toRfc4122(),
        ]));

        $history = Action::new(
            'history',
            'audit.history',
            'fa fa-clock-rotate-left',
        )->linkToUrl(fn(TeamMatch $match): string => AuditLogCrudController::historyUrl(
            $this->adminUrlGenerator,
            $match->id,
        ));

        return $actions
            ->add(Crud::PAGE_INDEX, $report)
            ->add(Crud::PAGE_INDEX, $manage)
            ->add(Crud::PAGE_INDEX, $history)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn(Action $action): Action => $action->displayIf(
                static fn(TeamMatch $match): bool => !$match->hasResult(),
            ))
            // Date, venue and status are changed on the page "Spiel verwalten", the result in the report.
            ->disable(Action::EDIT, Action::BATCH_DELETE);
    }

    /**
     * No form in the admin: old links lead to the page "Spiel verwalten".
     */
    #[Override]
    public function edit(AdminContext $context): Response
    {
        $match = $context->getEntity()->getInstance();

        return (
            $match instanceof TeamMatch
                ? $this->redirectToRoute('app_match_manage', ['id' => $match->id->toRfc4122()])
                : throw $this->createNotFoundException()
        );
    }

    #[Override]
    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        if ($entityInstance->hasResult()) {
            throw new \LogicException('Matches with a result cannot be deleted.');
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }

    #[Override]
    protected function formType(): string
    {
        return PairingType::class;
    }

    #[Override]
    protected function newFormData(): object
    {
        return new PairingData();
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        throw new \LogicException('Matches are changed on the page "Spiel verwalten".');
    }

    #[Override]
    protected function createFromFormData(object $data): object
    {
        return $this->scheduler->createLeagueMatch(
            $data->group ?? throw new \LogicException('Validated form data is incomplete.'),
            $data->homeTeam ?? throw new \LogicException('Validated form data is incomplete.'),
            $data->awayTeam ?? throw new \LogicException('Validated form data is incomplete.'),
            $data->scheduledAt,
            $data->venue,
        );
    }

    #[Override]
    protected function updateFromFormData(object $entity, object $data): void
    {
        throw new \LogicException('Matches are changed on the page "Spiel verwalten".');
    }

    /**
     * "Gruppe A1", or "Cup Kategorie B – Final".
     */
    private function groupOrRound(TeamMatch $match): string
    {
        $round = $this->cupMatchNames->round($match);

        if (null === $round) {
            return $match->group->name ?? '–';
        }

        return $this->translator->trans(
            'pairing.cup_round',
            ['%category%' => $match->category->name ?? '', '%round%' => $round->trans($this->translator)],
            'admin',
        );
    }

    /**
     * The team, or where it comes from in the cup ("Sieger Halbfinal 1").
     */
    private function teamLabel(TeamMatch $match, Side $side): string
    {
        $team = Side::Home === $side ? $match->homeTeam : $match->awayTeam;

        return $team->name ?? $this->cupMatchNames->openTeam($match, $side)?->trans($this->translator) ?? '–';
    }
}
