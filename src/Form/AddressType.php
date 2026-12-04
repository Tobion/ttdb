<?php

declare(strict_types=1);

namespace App\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Postal address sub-form, shared by the admin (persons) and the club area (venues). Its labels live
 * in the default "messages" translation domain (address.*), independent of the embedding form.
 */
final class AddressType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('street', TextType::class, ['label' => 'address.street'])->add('zip', TextType::class, [
            'label' => 'address.zip',
        ])->add('city', TextType::class, ['label' => 'address.city']);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AddressData::class,
            'label' => 'address.label',
            'translation_domain' => 'messages',
            // An address is always optional (all parts nullable); also hides the "required" marker.
            'required' => false,
        ]);
    }
}
