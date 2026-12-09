<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Competition\CompetitionType;
use App\Entity\Player;
use App\Entity\Team;
use App\Form\Admin\CompetitionChoiceType;
use App\Form\Admin\TeamAssignmentData;
use App\Form\Admin\TeamAssignmentType;
use App\Repository\TeamRepository;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Override;

/**
 * Teams of all clubs: the TK assigns category and group (league) or category and seed (cup). Teams and
 * their players are registered by the clubs (club admin area, where the TK has access to every club).
 *
 * @extends DtoCrudController<Team, TeamAssignmentData>
 */
final class TeamCrudController extends DtoCrudController
{
    public function __construct(
        private readonly TeamRepository $teams,
    ) {}

    #[Override]
    public static function getEntityFqcn(): string
    {
        return Team::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('team.singular')
            ->setEntityLabelInPlural('team.plural')
            ->setDefaultSort(['competition' => 'DESC', 'category' => 'ASC', 'slug' => 'ASC'])
            // Teams still to be assigned first, in a list of their own (see configureResponseParameters()).
            ->overrideTemplate('crud/index', 'admin/team_index.html.twig')
            ->setSearchFields(['slug', 'club.name', 'club.shortName']);
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('competitionLabel', 'team.competition')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(static fn(
                mixed $value,
                Team $team,
            ): string => CompetitionChoiceType::label($team->competition));
        yield TextField::new('name', 'team.name')->setSortable(false);
        yield TextField::new('category.name', 'team.category')->setSortable(false);
        yield TextField::new('group.name', 'team.group')->setSortable(false);
        yield IntegerField::new('seed', 'team.seed')->hideOnIndex();
        yield TextField::new('players', 'team.players')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->formatValue(static fn(mixed $value, Team $team): string => implode(', ', array_map(
                static fn(Player $player): string => $player->person->fullName,
                $team->players(),
            )));
        yield TextField::new('captain.fullName', 'team.captain')->hideOnIndex();
        yield TextField::new('venue.name', 'team.venue')->hideOnIndex();
        yield DateField::new('withdrawnAt', 'team.withdrawn_at')->hideOnIndex();
    }

    /**
     * Everything the list shows in one query (competition, club, category, group, players).
     */
    #[Override]
    public function createIndexQueryBuilder(
        SearchDto $searchDto,
        EntityDto $entityDto,
        FieldCollection $fields,
        FilterCollection $filters,
    ): QueryBuilder {
        $queryBuilder = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);
        $aliases = $queryBuilder->getAllAliases();

        // The default sort already joins competition and category under these aliases ("group" is reserved).
        foreach ([
            'competition' => 'competition',
            'category' => 'category',
            'club' => 'club',
            'group' => 'matchGroup',
        ] as $association => $alias) {
            if (!in_array($alias, $aliases, strict: true)) {
                $queryBuilder->leftJoin('entity.' . $association, $alias);
            }

            $queryBuilder->addSelect($alias);
        }

        // Teams still to be assigned are listed above, on their own.
        $queryBuilder
            ->andWhere('NOT ' . TeamRepository::UNASSIGNED)
            ->setParameter('leagueType', CompetitionType::League)
            ->setParameter('cupType', CompetitionType::Cup);

        return $queryBuilder
            ->leftJoin('competition.season', 'season')
            ->leftJoin('entity.teamPlayers', 'teamPlayer')
            ->leftJoin('teamPlayer.player', 'player')
            ->leftJoin('player.person', 'person')
            ->addSelect('season', 'teamPlayer', 'player', 'person');
    }

    /**
     * The index page lists the teams still to be assigned first (new registrations of the clubs).
     */
    #[Override]
    public function configureResponseParameters(KeyValueStore $responseParameters): KeyValueStore
    {
        if (Crud::PAGE_INDEX === $responseParameters->get('pageName')) {
            $responseParameters->set('unassigned', $this->teams->findUnassigned());
        }

        return parent::configureResponseParameters($responseParameters);
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('competition', 'team.competition')->setFormTypeOption(
            'value_type_options.choice_label',
            CompetitionChoiceType::label(...),
        ))->add(EntityFilter::new('club', 'team.club')->setFormTypeOption('value_type_options.choice_label', 'name'));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        // Only league teams have a public page (SPEC §4.1: no cup team pages).
        $publicPage = Action::new('publicPage', 'action.public_page', 'fa fa-arrow-up-right-from-square')
            ->linkToUrl(fn(Team $team): string => $this->generateUrl('app_team_show', [
                'season' => $team->competition->season->slug,
                'slug' => $team->slug,
            ]))
            ->setHtmlAttributes(['target' => '_blank', 'rel' => 'noopener'])
            ->displayIf(static fn(Team $team): bool => CompetitionType::League === $team->competition->type);

        return $actions->add(Crud::PAGE_INDEX, Action::DETAIL)->disable(
            Action::NEW,
            Action::DELETE,
            Action::BATCH_DELETE,
        )->add(Crud::PAGE_INDEX, $publicPage)->add(Crud::PAGE_DETAIL, $publicPage);
    }

    #[Override]
    protected function formType(): string
    {
        return TeamAssignmentType::class;
    }

    #[Override]
    protected function formOptions(?object $entity): array
    {
        return null === $entity ? [] : ['competition' => $entity->competition];
    }

    #[Override]
    protected function newFormData(): object
    {
        throw new \LogicException('Teams are registered by the clubs.');
    }

    #[Override]
    protected function editFormData(object $entity): object
    {
        return TeamAssignmentData::fromEntity($entity);
    }

    #[Override]
    protected function createFromFormData(object $data): object
    {
        throw new \LogicException('Teams are registered by the clubs.');
    }

    #[Override]
    protected function updateFromFormData(object $entity, object $data): void
    {
        $data->applyTo($entity);
    }
}
