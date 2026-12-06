<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ContentBlockType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('body', TextareaType::class, [
            'label' => 'content.body',
            'help' => 'content.body_help',
            'help_html' => true,
            'required' => false,
            'attr' => ['rows' => 16, 'class' => 'font-monospace'],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ContentBlockData::class,
            'translation_domain' => 'admin',
            'edit' => true,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
