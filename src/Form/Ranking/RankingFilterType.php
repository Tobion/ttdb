<?php

declare(strict_types=1);

namespace App\Form\Ranking;

use App\Entity\Club;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SearchType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * GET filter form of the Elo ranking: club, name, inactive players; the sort comes from the column headers.
 */
final class RankingFilterType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', SearchType::class, [
            'label' => 'ranking.name',
            'required' => false,
        ])->add('club', EntityType::class, [
            'label' => 'ranking.club',
            'class' => Club::class,
            'choice_label' => 'shortName',
            'choice_value' => 'slug',
            'placeholder' => 'schedule.all',
            'required' => false,
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('club')
                ->orderBy('club.shortName'),
        ])->add('inactive', CheckboxType::class, [
            'label' => 'ranking.inactive',
            'required' => false,
        ])->add('sort', HiddenType::class, ['empty_data' => 'elo']);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RankingFilter::class,
            'method' => 'GET',
            'csrf_protection' => false,
        ]);
    }
}
