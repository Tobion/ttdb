<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Club;
use App\Entity\Person;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class AccountType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if (!$options['edit']) {
            $builder->add('person', EntityType::class, [
                'label' => 'account.person',
                'help' => 'account.person_help',
                'class' => Person::class,
                'choice_label' => static fn(Person $person): string => $person->sortName,
                'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('p')
                    ->orderBy('p.lastName')
                    ->addOrderBy('p.firstName'),
                'required' => false,
                'placeholder' => 'account.new_person',
            ])->add('firstName', TextType::class, [
                'label' => 'person.first_name',
                'required' => false,
            ])->add('lastName', TextType::class, ['label' => 'person.last_name', 'required' => false]);
        }

        $builder->add('email', EmailType::class, [
            'label' => 'account.email',
            'help' => 'account.email_help',
        ])->add('tk', CheckboxType::class, [
            'label' => 'account.tk',
            'required' => false,
        ])->add('clubs', EntityType::class, [
            'label' => 'account.clubs',
            'help' => 'account.clubs_help',
            'class' => Club::class,
            'choice_label' => 'name',
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('c')
                ->orderBy('c.name'),
            'multiple' => true,
            'expanded' => true,
            'required' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AccountData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
