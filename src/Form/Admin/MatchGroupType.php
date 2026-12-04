<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Competition\CompetitionType as Type;
use App\Domain\Standings\RuleSet;
use App\Entity\Category;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class MatchGroupType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('category', EntityType::class, [
            'label' => 'group.category',
            'class' => Category::class,
            'choice_label' => static fn(Category $category): string => sprintf(
                '%s – %s',
                CompetitionChoiceType::label($category->competition),
                $category->name,
            ),
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('c')
                ->join('c.competition', 'competition')
                ->join('competition.season', 's')
                ->andWhere('competition.type = :league')
                ->setParameter('league', Type::League->value)
                ->orderBy('s.startsOn', 'DESC')
                ->addOrderBy('c.sort'),
            'disabled' => $options['edit'],
        ])->add('code', TextType::class, [
            'label' => 'group.code',
            'help' => 'group.code_help',
        ])->add('ruleSet', EnumType::class, [
            'label' => 'group.rule_set',
            'help' => 'group.rule_set_help',
            'class' => RuleSet::class,
            'choice_label' => static fn(RuleSet $ruleSet): string => 'group.rule_set_' . $ruleSet->value,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MatchGroupData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
