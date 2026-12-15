<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Season;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use SortDirection;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class BlockedDateType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $date = ['widget' => 'single_text', 'input' => 'datetime_immutable'];

        $builder->add('season', EntityType::class, [
            'label' => 'blocked_date.season',
            'class' => Season::class,
            'choice_label' => 'label',
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository->createQueryBuilder(
                's',
            )->orderBy('s.startsOn', SortDirection::Descending),
            'disabled' => $options['edit'],
        ])->add('dateFrom', DateType::class, [
            'label' => 'blocked_date.date_from',
            ...$date,
        ])->add('dateTo', DateType::class, [
            'label' => 'blocked_date.date_to',
            ...$date,
        ])->add('reason', TextType::class, ['label' => 'blocked_date.reason']);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => BlockedDateData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
