<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Classification;
use App\Entity\Game;
use App\Entity\GamePlayer;
use App\Entity\GameSet;
use App\Entity\MatchLineup;
use App\Entity\PlayerRegistration;
use App\Entity\TeamPlayer;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * The records whose audit entries make up the history of a record: the record itself and the parts it consists
 * of – a match with its games, their sets and players and its lineups; a player with classifications,
 * registrations and team memberships. Parts that exist now are found in their tables, parts deleted since (e.g.
 * games replaced by a correction) through the log entry of their creation.
 */
final readonly class AuditHistoryQuery
{
    /**
     * Part => [table, column of the parent, field of the parent in the creation's log entry].
     */
    private const array PARTS = [
        Game::class => ['game', 'match_id', 'match'],
        GameSet::class => ['game_set', 'game_id', 'game'],
        GamePlayer::class => ['game_player', 'game_id', 'game'],
        MatchLineup::class => ['match_lineup', 'match_id', 'match'],
        Classification::class => ['classification', 'player_id', 'player'],
        PlayerRegistration::class => ['player_registration', 'player_id', 'player'],
        TeamPlayer::class => ['team_player', 'player_id', 'player'],
    ];

    /** Match → game → set: parts of parts are two levels deep at most. */
    private const int MAX_DEPTH = 2;

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @return list<string> ids (RFC 4122), the record's first
     */
    public function relatedIds(Uuid $id): array
    {
        $found = [$id->toRfc4122() => true];
        $parents = [$id->toRfc4122()];

        for ($depth = 0; $depth < self::MAX_DEPTH && [] !== $parents; ++$depth) {
            $parts = array_diff($this->partIds($parents), array_keys($found));
            foreach ($parts as $part) {
                $found[$part] = true;
            }

            $parents = array_values($parts);
        }

        return array_keys($found);
    }

    /**
     * @param list<string> $parents
     *
     * @return list<string>
     */
    private function partIds(array $parents): array
    {
        $selects = [];
        $parameters = ['parents' => $parents];
        $types = ['parents' => ArrayParameterType::STRING];
        $index = 0;
        foreach (self::PARTS as $class => [$table, $column, $field]) {
            $selects[] = sprintf('SELECT id::text FROM %s WHERE %s IN (:parents)', $table, $column);
            $selects[] = sprintf(
                "SELECT entity_id::text FROM audit_log WHERE action = 'create' AND entity_class = :class%d"
                . " AND changes->>'%s' IN (:parents)",
                $index,
                $field,
            );
            $parameters['class' . $index] = $class;
            ++$index;
        }

        /** @var list<string> */
        return $this->connection->fetchFirstColumn(implode(' UNION ', $selects), $parameters, $types);
    }
}
