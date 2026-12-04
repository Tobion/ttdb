<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Standings\RuleSet;
use App\Entity\MatchGroup;
use App\Form\Admin\CompetitionChoiceType;
use App\Form\Admin\MatchGroupData;
use App\Form\Admin\MatchGroupType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;

/**
 * Groups of the league categories with their rule set (SPEC §2.2).
 *
 * @extends DtoCrudController<MatchGroup, MatchGroupData>
 */
final class MatchGroupCrudController extends DtoCrudController
{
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
            ->setDefaultSort(['code' => 'ASC'])
            ->setSearchFields(['code']);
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
        yield TextField::new('code', 'group.code');
        yield ChoiceField::new('ruleSet', 'group.rule_set')->setChoices([
            'group.rule_set_firmensport' => RuleSet::Firmensport,
            'group.rule_set_stt' => RuleSet::Stt,
        ]);
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::DELETE, Action::BATCH_DELETE);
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
