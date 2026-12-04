<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class PersonType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $optional = ['required' => false];

        $builder
            ->add('firstName', TextType::class, ['label' => 'person.first_name'])
            ->add('lastName', TextType::class, ['label' => 'person.last_name'])
            ->add('email', EmailType::class, ['label' => 'person.email', ...$optional])
            ->add('phoneMobile', TelType::class, ['label' => 'person.phone_mobile', ...$optional])
            ->add('phoneBusiness', TelType::class, ['label' => 'person.phone_business', ...$optional])
            ->add('phonePrivate', TelType::class, ['label' => 'person.phone_private', ...$optional])
            ->add('company', TextType::class, ['label' => 'person.company', ...$optional])
            ->add('department', TextType::class, ['label' => 'person.department', ...$optional])
            ->add('address', AddressType::class, ['label' => 'person.address']);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PersonData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
