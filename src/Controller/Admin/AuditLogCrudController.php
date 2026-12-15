<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Audit\Auditable;
use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditRecordLabels;
use App\Entity\AuditLog;
use App\Query\AuditHistoryQuery;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Collection\EntityCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Override;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The audit log (SPEC §8 `audit_log`), read-only: who changed which record when, and what. The "history"
 * actions of matches, players and registrations open it filtered to one record ({@see historyUrl()}).
 *
 * @extends AbstractCrudController<AuditLog>
 */
final class AuditLogCrudController extends AbstractCrudController
{
    private const array ACTION_BADGES = [
        'create' => 'success',
        'update' => 'info',
        'delete' => 'danger',
    ];

    public function __construct(
        private readonly AuditRecordLabels $labels,
        private readonly AuditHistoryQuery $history,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {}

    /**
     * The history of one record: its entries and those of its parts (e.g. a match's games and sets).
     */
    public static function historyUrl(AdminUrlGeneratorInterface $generator, Uuid $id): string
    {
        return $generator
            ->unsetAll()
            ->setController(self::class)
            ->setAction(Action::INDEX)
            ->set('filters', ['entityId' => ['comparison' => '=', 'value' => $id->toRfc4122()]])
            ->generateUrl();
    }

    #[Override]
    public static function getEntityFqcn(): string
    {
        return AuditLog::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('audit.singular')
            ->setEntityLabelInPlural('audit.plural')
            ->setDefaultSort(['occurredAt' => 'DESC', 'id' => 'DESC'])
            ->setSearchFields(null)
            ->setHelp(Crud::PAGE_INDEX, 'audit.index_help')
            ->setDateTimeFormat('dd.MM.yyyy HH:mm:ss');
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        yield DateTimeField::new('occurredAt', 'audit.occurred_at');
        yield ChoiceField::new('action', 'audit.action')->setChoices(array_combine(
            array_keys($this->actionChoices()),
            AuditAction::cases(),
        ))->renderAsBadges(self::ACTION_BADGES);
        yield ChoiceField::new('entityClass', 'audit.type')->setChoices($this->typeChoices());
        yield TextField::new('record', 'audit.record')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->setTemplatePath('admin/audit_log/record.html.twig');
        yield TextField::new('actor', 'audit.actor')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->setTemplatePath('admin/audit_log/actor.html.twig');
        yield TextField::new('changeList', 'audit.changes')
            ->setVirtual(true)
            ->setValue('')
            ->setSortable(false)
            ->setTemplatePath('admin/audit_log/changes.html.twig');
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        $filters->add(AuditSubjectFilter::new(
            'entityId',
            'audit.record_history',
            $this->history->relatedIds(...),
        ))->add(ChoiceFilter::new('entityClass', 'audit.type')->setChoices($this->typeChoices()))->add(
            ChoiceFilter::new('action', 'audit.action')->setChoices($this->actionChoices()),
        );

        // EasyAdmin rejects a choice filter without choices: no user has changed anything yet (e.g. right after
        // the test instance's reset, which empties the log).
        $actors = $this->labels->actorChoices();
        if ([] !== $actors) {
            $filters->add(ChoiceFilter::new('actorId', 'audit.actor')->setChoices($actors));
        }

        return $filters->add(DateTimeFilter::new('occurredAt', 'audit.occurred_at'));
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $history = Action::new(
            'history',
            'audit.history',
            'fa fa-clock-rotate-left',
        )->linkToUrl(fn(AuditLog $log): string => self::historyUrl($this->adminUrlGenerator, $log->entityId));

        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)->add(
            Crud::PAGE_INDEX,
            Action::DETAIL,
        )->add(Crud::PAGE_INDEX, $history)->add(Crud::PAGE_DETAIL, $history);
    }

    /**
     * Names of the page's records and users in a few queries instead of several per row.
     */
    #[Override]
    public function configureResponseParameters(KeyValueStore $responseParameters): KeyValueStore
    {
        $this->primeList($responseParameters->get('entities'));
        $this->primeDetail($responseParameters->get('entity'));

        return $responseParameters;
    }

    private function primeList(mixed $entities): void
    {
        if (!$entities instanceof EntityCollection) {
            return;
        }

        $logs = [];
        foreach ($entities as $entity) {
            $instance = $entity->getInstance();
            if ($instance instanceof AuditLog) {
                $logs[] = $instance;
            }
        }

        $this->labels->prime($logs);
    }

    private function primeDetail(mixed $entity): void
    {
        $log = $entity instanceof EntityDto ? $entity->getInstance() : null;
        if ($log instanceof AuditLog) {
            $this->labels->primeWithReferences($log);
        }
    }

    /**
     * @return array<string, string> label key => value
     */
    private function actionChoices(): array
    {
        $choices = [];
        foreach (AuditAction::cases() as $action) {
            $choices['audit.action_' . $action->value] = $action->value;
        }

        return $choices;
    }

    /**
     * The audited entity types by name.
     *
     * @return array<string, string> name => class
     */
    private function typeChoices(): array
    {
        $choices = [];
        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            $class = $metadata->getName();
            if ([] === $metadata->getReflectionClass()->getAttributes(Auditable::class)) {
                continue;
            }

            $short = $metadata->getReflectionClass()->getShortName();
            $choices[$this->translator->trans('audit.type_name.' . $short, [], 'admin')] = $class;
        }

        ksort($choices);

        return $choices;
    }
}
