<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Competition;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Override;
use SortDirection;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Select of competitions labelled "Mannschaftsmeisterschaft 2027/28", newest season first.
 */
final class CompetitionChoiceType extends AbstractType
{
    /**
     * "Mannschaftsmeisterschaft ZH 2027/28": with the region, as several regions' competitions share their names.
     */
    public static function label(Competition $competition): string
    {
        return $competition->name . ' ' . $competition->season->label;
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => Competition::class,
            'choice_label' => self::label(...),
            'query_builder' => static fn(EntityRepository $repository): QueryBuilder => $repository
                ->createQueryBuilder('c')
                ->join('c.season', 's')
                ->join('s.region', 'r')
                ->addSelect('s', 'r')
                ->orderBy('s.startsOn', SortDirection::Descending)
                ->addOrderBy('c.type', SortDirection::Descending),
        ]);
    }

    #[Override]
    public function getParent(): string
    {
        return EntityType::class;
    }
}
