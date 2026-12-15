<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Competition\CompetitionType;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use SortDirection;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TournamentRoundType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $date = ['widget' => 'single_text', 'input' => 'datetime_immutable'];

        $builder->add('competition', CompetitionChoiceType::class, [
            'label' => 'tournament_round.competition',
            'disabled' => $options['edit'],
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('c')
                ->join('c.season', 's')
                ->addSelect('s')
                ->andWhere('c.type = :tournament')
                ->setParameter('tournament', CompetitionType::Tournament)
                ->orderBy('s.startsOn', SortDirection::Descending),
        ])->add('number', IntegerType::class, [
            'label' => 'tournament_round.number',
            'help' => 'tournament_round.number_help',
            'disabled' => $options['edit'],
        ])->add('name', TextType::class, [
            'label' => 'tournament_round.name',
            'help' => 'tournament_round.name_help',
        ])->add('weekFrom', DateType::class, [
            'label' => 'tournament_round.week_from',
            ...$date,
        ])->add('weekTo', DateType::class, [
            'label' => 'tournament_round.week_to',
            ...$date,
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TournamentRoundData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }
}
