<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class RatingCloseType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('classify', CheckboxType::class, [
            'label' => 'rating_close.classify',
            'label_translation_parameters' => ['%season%' => $options['next_season']],
            'help' => $options['can_classify'] ? 'rating_close.classify_help' : 'rating_close.classify_past',
            'required' => false,
            'disabled' => !$options['can_classify'],
        ])->add('freeze', CheckboxType::class, [
            'label' => 'rating_close.freeze',
            'label_translation_parameters' => ['%season%' => $options['season']],
            'help' => $options['can_freeze'] ? 'rating_close.freeze_help' : 'rating_close.freeze_done',
            'required' => false,
            'disabled' => !$options['can_freeze'],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RatingCloseData::class,
            'translation_domain' => 'admin',
            'can_classify' => true,
            'can_freeze' => true,
            'next_season' => '',
            'season' => '',
        ]);
        $resolver->setAllowedTypes('can_classify', 'bool');
        $resolver->setAllowedTypes('can_freeze', 'bool');
        $resolver->setAllowedTypes('season', 'string');
        $resolver->setAllowedTypes('next_season', 'string');
    }
}
