<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Domain\Match\MatchStatus;
use App\Entity\GamePlayer;
use App\Entity\MatchLineup;
use App\Entity\MatchScoresheet;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use EasyCorp\Bundle\EasyAdminBundle\Form\Filter\Type\BooleanFilterType;

/**
 * Yes/no filter of the match list on a condition that is not a property (unmapped): "yes" lists the
 * matches meeting it, "no" the others.
 */
final class MatchConditionFilter implements FilterInterface
{
    use FilterTrait;

    private MatchCondition $condition = MatchCondition::UnknownPlayers;
    private \DateTimeImmutable $now;

    /**
     * @param \DateTimeImmutable $now reference time of {@see MatchCondition::AwaitingResult}
     */
    public static function new(
        string $propertyName,
        string $label,
        MatchCondition $condition,
        \DateTimeImmutable $now,
    ): self {
        $filter = new self()
            ->setFilterFqcn(self::class)
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setFormType(BooleanFilterType::class)
            ->setFormTypeOption('translation_domain', 'EasyAdminBundle')
            ->setFormTypeOption('mapped', false);
        $filter->condition = $condition;
        $filter->now = $now;

        return $filter;
    }

    public function apply(
        QueryBuilder $queryBuilder,
        FilterDataDto $filterDataDto,
        ?FieldDto $fieldDto,
        EntityDto $entityDto,
    ): void {
        $alias = $filterDataDto->getEntityAlias();
        $parameter = $filterDataDto->getParameterName();
        $condition = match ($this->condition) {
            MatchCondition::UnknownPlayers => sprintf(
                '(EXISTS (SELECT 1 FROM %1$s lineup WHERE lineup.match = %3$s AND lineup.player IS NULL)'
                . ' OR EXISTS (SELECT 1 FROM %2$s gamePlayer JOIN gamePlayer.game game'
                . ' WHERE game.match = %3$s AND gamePlayer.player IS NULL))',
                MatchLineup::class,
                GamePlayer::class,
                $alias,
            ),
            MatchCondition::Scoresheet => sprintf(
                'EXISTS (SELECT 1 FROM %s scoresheet WHERE scoresheet.match = %s)',
                MatchScoresheet::class,
                $alias,
            ),
            MatchCondition::AwaitingResult => sprintf(
                '(%1$s.scheduledAt < :%2$s_now AND %1$s.status IN (:%2$s_open))',
                $alias,
                $parameter,
            ),
        };

        $queryBuilder->andWhere(true === $filterDataDto->getValue() ? $condition : sprintf('NOT %s', $condition));

        if (MatchCondition::AwaitingResult === $this->condition) {
            $queryBuilder->setParameter($parameter . '_now', $this->now)->setParameter($parameter . '_open', [
                MatchStatus::Scheduled,
                MatchStatus::Postponed,
            ]);
        }
    }
}
