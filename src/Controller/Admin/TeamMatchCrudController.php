<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Match\MatchScheduler;
use App\Entity\AppUser;
use App\Entity\GamePlayer;
use App\Entity\MatchLineup;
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
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Override;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * League pairings (TK): create matches by hand until the schedule generator exists (M6), change date,
 * time and venue (recorded as schedule history), delete matches without result. Results are entered
 * and corrected on the match page. "?unknown=1" lists matches with unknown players.
 *
 * @extends DtoCrudController<TeamMatch, PairingData>
 */
final class TeamMatchCrudController extends DtoCrudController
{
    public const string UNKNOWN_PLAYERS = 'unknown';

    public function __construct(
        private readonly MatchScheduler $scheduler,
        private readonly RequestStack $requestStack,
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
            ->setHelp(Crud::PAGE_INDEX, 'pairing.index_help');
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield DateTimeField::new('scheduledAt', 'pairing.scheduled_at');
        yield TextField::new('groupLabel', 'pairing.group')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(static fn(mixed $value, TeamMatch $match): string => $match->group->name ?? '–');
        yield TextField::new('homeTeam.name', 'pairing.home_team')->setSortable(false);
        yield TextField::new('awayTeam.name', 'pairing.away_team')->setSortable(false);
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
        return $filters->add(EntityFilter::new('competition', 'pairing.competition')->setFormTypeOption(
            'value_type_options.choice_label',
            CompetitionChoiceType::label(...),
        ))->add(EntityFilter::new('group', 'pairing.group')->setFormTypeOption(
            'value_type_options.choice_label',
            'name',
        ))->add(DateTimeFilter::new('scheduledAt', 'pairing.scheduled_at'));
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

        return $actions
            ->add(Crud::PAGE_INDEX, $report)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn(Action $action): Action => $action->displayIf(
                static fn(TeamMatch $match): bool => !$match->hasResult(),
            ))
            ->disable(Action::BATCH_DELETE);
    }

    #[Override]
    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters,
    ): QueryBuilder {
        $queryBuilder = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);

        if ($this->requestStack->getCurrentRequest()?->query->getBoolean(self::UNKNOWN_PLAYERS) ?? false) {
            $queryBuilder->andWhere(sprintf(
                '(EXISTS (SELECT 1 FROM %s lineup WHERE lineup.match = entity AND lineup.player IS NULL)'
                . ' OR EXISTS (SELECT 1 FROM %s gamePlayer JOIN gamePlayer.game game WHERE game.match = entity AND gamePlayer.player IS NULL))',
                MatchLineup::class,
                GamePlayer::class,
            ));
        }

        return $queryBuilder;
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
        return PairingData::fromEntity($entity);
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
        $user = $this->getUser();
        $this->scheduler->reschedule(
            $entity,
            $data->scheduledAt,
            $data->venue ?? $entity->homeTeam?->venue,
            $user instanceof AppUser ? $user : null,
        );
    }
}
