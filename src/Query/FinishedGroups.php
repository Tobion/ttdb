<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\MatchStatus;
use App\Entity\MatchGroup;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Which league groups are finished: all their matches are played or forfeited (cancelled ones aside) and at
 * least one was played – their first is the group winner.
 */
final readonly class FinishedGroups
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @param list<MatchGroup> $groups
     *
     * @return list<MatchGroup> the finished ones
     */
    public function of(array $groups): array
    {
        if ([] === $groups) {
            return [];
        }

        $finished = $this->connection->fetchFirstColumn(
            'SELECT group_id FROM team_match WHERE group_id IN (:groups) GROUP BY group_id
            HAVING COUNT(*) FILTER (WHERE status NOT IN (:done)) = 0 AND COUNT(*) FILTER (WHERE status IN (:finished)) > 0',
            [
                'groups' => array_map(static fn(MatchGroup $group): string => $group->id->toRfc4122(), $groups),
                'done' => [MatchStatus::Played->value, MatchStatus::Forfeit->value, MatchStatus::Cancelled->value],
                'finished' => [MatchStatus::Played->value, MatchStatus::Forfeit->value],
            ],
            [
                'groups' => ArrayParameterType::STRING,
                'done' => ArrayParameterType::STRING,
                'finished' => ArrayParameterType::STRING,
            ],
        );

        return array_values(array_filter($groups, static fn(MatchGroup $group): bool => in_array(
            $group->id->toRfc4122(),
            $finished,
            strict: true,
        )));
    }
}
