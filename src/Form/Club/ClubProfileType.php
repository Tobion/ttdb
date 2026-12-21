<?php

declare(strict_types=1);

namespace App\Form\Club;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Homepage and logo upload; "has_logo" adds the option to remove the current logo.
 */
final class ClubProfileType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('homepage', UrlType::class, [
            'label' => 'club_profile.homepage',
            'help' => 'club_profile.homepage_help',
            'required' => false,
            'default_protocol' => 'https',
        ])->add('logo', FileType::class, [
            'label' => 'club_profile.logo',
            'help' => 'club_profile.logo_help',
            'required' => false,
            'attr' => ['accept' => 'image/png,image/jpeg,image/webp,image/svg+xml'],
        ]);

        if (true === $options['has_logo']) {
            $builder->add('removeLogo', CheckboxType::class, [
                'label' => 'club_profile.remove_logo',
                'required' => false,
            ]);
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ClubProfileData::class,
            'translation_domain' => 'messages',
            'has_logo' => false,
        ]);
        $resolver->setAllowedTypes('has_logo', 'bool');
    }
}
