<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Competition\CompetitionType as Type;
use App\Domain\Standings\RuleSet;
use App\Entity\Category;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use SortDirection;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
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
                ->orderBy('s.startsOn', SortDirection::Descending)
                ->addOrderBy('c.sort'),
            'disabled' => $options['edit'],
        ])->add('name', TextType::class, [
            'label' => 'group.name',
            'help' => 'group.name_help',
        ])->add('ruleSet', EnumType::class, [
            'label' => 'group.rule_set',
            'help' => 'group.rule_set_help',
            'class' => RuleSet::class,
            'choice_label' => static fn(RuleSet $ruleSet): string => 'group.rule_set_' . $ruleSet->value,
        ])->add('promotionPlaces', IntegerType::class, [
            'label' => 'group.promotion_places',
            'help' => 'group.promotion_places_help',
            'attr' => ['min' => 0, 'max' => 20],
        ])->add('relegationPlaces', IntegerType::class, [
            'label' => 'group.relegation_places',
            'help' => 'group.relegation_places_help',
            'attr' => ['min' => 0, 'max' => 20],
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
