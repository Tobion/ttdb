<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Classification;
use App\Entity\Season;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ClassificationType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('season', EntityType::class, [
            'label' => 'classification.season',
            'class' => Season::class,
            'choice_label' => 'label',
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository->createQueryBuilder(
                's',
            )->orderBy('s.startsOn', 'DESC'),
        ])->add('value', IntegerType::class, [
            'label' => 'classification.value',
            'attr' => ['min' => Classification::MIN_VALUE, 'max' => Classification::MAX_VALUE],
        ])->add('provisional', CheckboxType::class, [
            'label' => 'classification.provisional',
            'help' => 'classification.provisional_help',
            'required' => false,
        ])->add('validFrom', DateType::class, [
            'label' => 'classification.valid_from',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
        ])->add('resetsRating', CheckboxType::class, [
            'label' => 'classification.resets_rating',
            'help' => 'classification.resets_rating_help',
            'required' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ClassificationData::class,
            'translation_domain' => 'admin',
        ]);
    }
}
