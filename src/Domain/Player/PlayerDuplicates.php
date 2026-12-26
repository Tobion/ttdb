<?php

declare(strict_types=1);

namespace App\Domain\Player;

use App\Domain\Person\PersonMerger;
use App\Domain\Rating\RatingRebuild;
use App\Entity\Player;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Finds persons registered as several players – same first name, last name and e-mail (case and surrounding spaces
 * ignored, no e-mail on both counts as the same), mostly from the legacy import with a new licence number in a later
 * season – and merges them into the player with the highest licence number: registrations, games, line-ups, team
 * memberships, tournament entries, classifications and legacy import keys move to it (plain SQL, not in the audit
 * log), the other players are deleted and their person records merged ({@see PersonMerger}). Then the ratings are
 * rebuilt from the earliest season ({@see RatingRebuild}), so the kept player's history includes all games.
 * An e-mail address belongs to one person only (since 2026-12-26), so the remaining cases have none.
 */
final readonly class PlayerDuplicates
{
    /** Tables referring to the player, moved to the kept one (ratings are rebuilt instead). */
    private const array MOVED = [
        'player_registration',
        'game_player',
        'match_lineup',
        'team_player',
        'tournament_entry',
        'classification',
    ];

    /** Where two of the players appear together, the merge would break a unique index: table => grouping column. */
    private const array CONFLICTS = [
        'player_registration' => ['season_id', 'registered in the same season'],
        'team_player' => ['team_id', 'in the same team'],
        'tournament_entry' => ['competition_id', 'entered in the same tournament'],
        'game_player' => ['game_id', 'played in the same game'],
        'match_lineup' => ['match_id', 'in the same match line-up'],
    ];

    public function __construct(
        private Connection $connection,
        private EntityManagerInterface $entityManager,
        private PersonMerger $merger,
        private RatingRebuild $ratings,
    ) {}

    /**
     * @return list<PlayerDuplicate>
     */
    public function find(): array
    {
        /** @var list<array{id: string, name_key: string, seasons: ?string}> $rows */
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            WITH keyed AS (
                SELECT pl.id, pl.licence_number, p.last_name, p.first_name,
                       lower(trim(p.first_name)) || '|' || lower(trim(p.last_name)) || '|'
                           || lower(trim(coalesce(p.email, ''))) AS name_key
                FROM player pl
                JOIN person p ON p.id = pl.person_id
            )
            SELECT k.id, k.name_key,
                   (SELECT CASE WHEN min(s.name) = max(s.name) THEN min(s.name) ELSE min(s.name) || '–' || max(s.name) END
                    FROM player_registration r JOIN season s ON s.id = r.season_id
                    WHERE r.player_id = k.id) AS seasons
            FROM keyed k
            WHERE k.name_key IN (SELECT name_key FROM keyed GROUP BY name_key HAVING count(*) > 1)
            ORDER BY lower(k.last_name), lower(k.first_name), k.name_key, k.licence_number DESC NULLS LAST, k.id
            SQL);

        $groups = [];

        foreach ($rows as $row) {
            $groups[$row['name_key']][] = $row;
        }

        $duplicates = [];

        foreach ($groups as $group) {
            $players = array_map(fn(array $row): Player => $this->player($row['id']), $group);
            $seasons = array_column($group, column_key: 'seasons', index_key: 'id');
            [$kept, $removed] = [$players[0], array_slice($players, offset: 1)];
            \assert([] !== $removed, description: 'a group has at least two players');
            $duplicates[] = new PlayerDuplicate($kept, $removed, $seasons, $this->problemOf($players));
        }

        return $duplicates;
    }

    /**
     * Merges the cases and rebuilds the ratings, all in one transaction.
     *
     * @param list<PlayerDuplicate> $cases
     */
    public function merge(array $cases): void
    {
        $this->entityManager->wrapInTransaction(function () use ($cases): void {
            foreach ($cases as $case) {
                if (null !== $case->problem) {
                    throw new \LogicException(sprintf('Cannot merge: %s', $case->problem));
                }

                foreach ($case->removed as $removed) {
                    $this->mergeInto($case->kept, $removed);
                }
            }

            $this->ratings->rebuild();
        });
    }

    private function mergeInto(Player $kept, Player $removed): void
    {
        foreach (self::MOVED as $table) {
            $this->connection->executeStatement(sprintf('UPDATE %s SET player_id = ? WHERE player_id = ?', $table), [
                $kept->id->toRfc4122(),
                $removed->id->toRfc4122(),
            ]);
        }

        PersonMerger::moveLegacyKeys($this->entityManager, $removed->id, $kept->id);
        $person = $removed->person;
        // Its rating history and starting ratings go with it (ON DELETE CASCADE); the rebuild replays them.
        $this->entityManager->remove($removed);
        $this->entityManager->flush();
        $this->merger->merge($kept->person, $person);
    }

    /**
     * @param list<Player> $players the kept one first
     */
    private function problemOf(array $players): ?string
    {
        if (null === $players[0]->licenceNumber) {
            return 'no licence number – which one to keep?';
        }

        $ids = array_map(static fn(Player $player): string => $player->id->toRfc4122(), $players);
        $accounts = (int) $this->connection->fetchOne(
            'SELECT count(*) FROM app_user u JOIN player pl ON pl.person_id = u.person_id WHERE pl.id IN (?)',
            [$ids],
            [ArrayParameterType::STRING],
        );

        if ($accounts > 1) {
            return sprintf('%d records have a login account', $accounts);
        }

        foreach (self::CONFLICTS as $table => [$column, $problem]) {
            $clash = $this->connection->fetchOne(
                sprintf(
                    'SELECT 1 FROM %s WHERE player_id IN (?) GROUP BY %s HAVING count(*) > 1 LIMIT 1',
                    $table,
                    $column,
                ),
                [$ids],
                [ArrayParameterType::STRING],
            );

            if (false !== $clash) {
                return $problem;
            }
        }

        return null;
    }

    private function player(string $id): Player
    {
        $player = $this->entityManager->find(Player::class, $id);
        \assert($player instanceof Player, description: 'player found by id');

        return $player;
    }
}
