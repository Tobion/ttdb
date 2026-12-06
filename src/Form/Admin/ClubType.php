<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Form\Club\ClubProfileType;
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
        $builder->add('name', TextType::class, [
            'label' => 'club.name',
            'help' => 'club.name_help',
        ])->add('shortName', TextType::class, [
            'label' => 'club.short_name',
            'help' => 'club.short_name_help',
        ])->add('legacyId', IntegerType::class, [
            'label' => 'club.legacy_id',
            'help' => 'club.legacy_id_help',
            'required' => false,
        ])->add('profile', ClubProfileType::class, [
            'label' => false,
            'has_logo' => $options['has_logo'],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ClubData::class,
            'translation_domain' => 'admin',
            'edit' => false,
            'has_logo' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
        $resolver->setAllowedTypes('has_logo', 'bool');
    }
}
