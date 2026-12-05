<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Club;
use App\Form\Club\VenueType;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Club (fixed after creation) plus the same venue fields as in the club admin.
 */
final class VenueAdminType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('club', EntityType::class, [
                'label' => 'venue.club',
                'class' => Club::class,
                'choice_label' => 'name',
                'placeholder' => 'venue.choose_club',
                'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('c')
                    ->orderBy('c.name'),
                'disabled' => $options['edit'],
            ])
            // The venue fields are labelled in the "messages" domain (shared with the club admin).
            ->add('venue', VenueType::class, ['label' => false, 'translation_domain' => 'messages']);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => VenueAdminData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
