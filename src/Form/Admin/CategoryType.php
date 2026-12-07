<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CategoryType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('competition', CompetitionChoiceType::class, [
            'label' => 'category.competition',
            'disabled' => $options['edit'],
        ])->add('name', TextType::class, [
            'label' => 'category.name',
            'help' => 'category.name_help',
        ])->add('sort', IntegerType::class, [
            'label' => 'category.sort',
            'help' => 'category.sort_help',
        ])->add('classificationMin', IntegerType::class, [
            'label' => 'category.classification_min',
            'help' => 'category.classification_help',
            'required' => false,
        ])->add('classificationMax', IntegerType::class, [
            'label' => 'category.classification_max',
            'required' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CategoryData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
