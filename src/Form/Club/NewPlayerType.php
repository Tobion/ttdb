<?php

declare(strict_types=1);

namespace App\Form\Club;

use App\Entity\Classification;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class NewPlayerType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('firstName', TextType::class, [
            'label' => 'club_admin.player.first_name',
        ])->add('lastName', TextType::class, [
            'label' => 'club_admin.player.last_name',
        ])->add('email', EmailType::class, [
            'label' => 'club_admin.player.email',
            'required' => false,
        ])->add('phoneMobile', TelType::class, [
            'label' => 'club_admin.player.phone_mobile',
            'required' => false,
        ])->add('classification', IntegerType::class, [
            'label' => 'club_admin.player.classification',
            'help' => 'club_admin.player.classification_help',
            'attr' => ['min' => Classification::MIN_VALUE, 'max' => Classification::MAX_VALUE],
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => NewPlayerData::class]);
    }
}
