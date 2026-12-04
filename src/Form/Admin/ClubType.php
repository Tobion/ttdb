<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ClubType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('number', IntegerType::class, [
            'label' => 'club.number',
            'disabled' => $options['edit'],
        ])->add('name', TextType::class, [
            'label' => 'club.name',
            'help' => 'club.name_help',
        ])->add('shortName', TextType::class, ['label' => 'club.short_name', 'help' => 'club.short_name_help']);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ClubData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
