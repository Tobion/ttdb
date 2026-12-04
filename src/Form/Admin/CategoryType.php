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
        ])->add('code', TextType::class, [
            'label' => 'category.code',
            'help' => 'category.code_help',
        ])->add('name', TextType::class, ['label' => 'category.name'])->add('sort', IntegerType::class, [
            'label' => 'category.sort',
            'help' => 'category.sort_help',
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
