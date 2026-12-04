<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class AddressType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('street', TextType::class, [
            'label' => 'person.street',
            'required' => false,
        ])->add('zip', TextType::class, ['label' => 'person.zip', 'required' => false])->add('city', TextType::class, [
            'label' => 'person.city',
            'required' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AddressData::class,
            'translation_domain' => 'admin',
            // An address is always optional (all parts nullable); also hides the "required" marker.
            'required' => false,
        ]);
    }
}
