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
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RatingCloseData::class,
            'translation_domain' => 'admin',
            'can_classify' => true,
            'next_season' => '',
        ]);
        $resolver->setAllowedTypes('can_classify', 'bool');
        $resolver->setAllowedTypes('next_season', 'string');
    }
}
