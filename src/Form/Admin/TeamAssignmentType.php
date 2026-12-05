<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Competition\CompetitionType as Type;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TeamAssignmentType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $competition = $options['competition'] instanceof Competition
            ? $options['competition']
            : throw new \LogicException('The "competition" option is required.');

        $builder->add('category', EntityType::class, [
            'label' => 'team.category',
            'class' => Category::class,
            'choice_label' => 'name',
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('c')
                ->andWhere('c.competition = :competition')
                ->setParameter('competition', $competition)
                ->orderBy('c.sort'),
            'required' => false,
            'placeholder' => 'team.not_assigned',
        ]);

        if (Type::Cup === $competition->type) {
            $builder->add('seed', IntegerType::class, ['label' => 'team.seed', 'required' => false]);
        }

        if (Type::League === $competition->type) {
            $builder->add('group', EntityType::class, [
                'label' => 'team.group',
                'class' => MatchGroup::class,
                'choice_label' => 'name',
                'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('g')
                    ->join('g.category', 'c')
                    ->andWhere('c.competition = :competition')
                    ->setParameter('competition', $competition)
                    ->orderBy('c.sort')
                    ->addOrderBy('g.name'),
                'required' => false,
                'placeholder' => 'team.not_assigned',
            ]);
        }

        $builder->add('withdrawnAt', DateType::class, [
            'label' => 'team.withdrawn_at',
            'help' => 'team.withdrawn_at_help',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'required' => false,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TeamAssignmentData::class,
            'translation_domain' => 'admin',
            'edit' => true,
        ]);
        $resolver->setRequired('competition');
        $resolver->setAllowedTypes('competition', Competition::class);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
