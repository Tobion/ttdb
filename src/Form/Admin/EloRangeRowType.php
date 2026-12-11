<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class EloRangeRowType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('minElo', IntegerType::class, [
            'label' => 'elo_range.min_elo',
            'required' => false,
        ])->add('startingElo', IntegerType::class, [
            'label' => 'elo_range.starting_elo',
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EloRangeRowData::class,
            'translation_domain' => 'admin',
        ]);
    }
}
