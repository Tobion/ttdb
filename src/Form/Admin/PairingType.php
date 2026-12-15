<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Competition\CompetitionType as Type;
use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Entity\Venue;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use SortDirection;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class PairingType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $edit = true === $options['edit'];
        $builder->add('group', EntityType::class, [
            'label' => 'pairing.group',
            'class' => MatchGroup::class,
            'choice_label' => static fn(MatchGroup $group): string => sprintf(
                '%s – %s',
                CompetitionChoiceType::label($group->category->competition),
                $group->name,
            ),
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('g')
                ->join('g.category', 'c')
                ->join('c.competition', 'competition')
                ->join('competition.season', 's')
                ->orderBy('s.startsOn', SortDirection::Descending)
                ->addOrderBy('c.sort')
                ->addOrderBy('g.name'),
            'disabled' => $edit,
        ])->add('homeTeam', EntityType::class, self::teamField('pairing.home_team', $edit))->add('awayTeam', EntityType::class, self::teamField('pairing.away_team', $edit))->add('scheduledAt', DateTimeType::class, [
            'label' => 'pairing.scheduled_at',
            'help' => $edit ? 'pairing.scheduled_at_help' : null,
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            'required' => false,
        ])->add('venue', EntityType::class, [
            'label' => 'pairing.venue',
            'help' => 'pairing.venue_help',
            'class' => Venue::class,
            'choice_label' => static fn(Venue $venue): string => $venue->name . ' (' . $venue->club->shortName . ')',
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('v')
                ->join('v.club', 'club')
                ->andWhere('v.active = true')
                ->orderBy('club.shortName')
                ->addOrderBy('v.name'),
            'required' => false,
            'placeholder' => 'pairing.home_venue',
        ]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PairingData::class,
            'translation_domain' => 'admin',
            'edit' => false,
        ]);
        $resolver->setAllowedTypes('edit', 'bool');
    }

    /**
     * @return array<string, mixed>
     */
    private static function teamField(string $label, bool $disabled): array
    {
        return [
            'label' => $label,
            'class' => Team::class,
            'choice_label' => static fn(Team $team): string => $team->name . ' (' . ($team->group->name ?? '–') . ')',
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('t')
                ->join('t.competition', 'competition')
                ->join('t.club', 'club')
                ->join('competition.season', 's')
                ->andWhere('competition.type = :league')
                ->andWhere('t.group IS NOT NULL')
                ->setParameter('league', Type::League->value)
                ->orderBy('s.startsOn', SortDirection::Descending)
                ->addOrderBy('club.shortName')
                ->addOrderBy('t.number'),
            'disabled' => $disabled,
        ];
    }
}
