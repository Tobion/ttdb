<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\GameStatus;
use App\Domain\Match\GameType;
use App\Domain\Match\MatchStatus;
use App\Domain\Player\CurrentClassification;
use App\Entity\Player;
use App\Entity\Team;
use App\Repository\PlayerRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Who played for a team (SPEC §2.1 player usage): regular players (also without matches) and substitutes
 * with their team matches and singles score, plus the doubles pairs. A player at a lineup position or in
 * the doubles counts as having played the match; walkovers and games not played do not count in the
 * scores; unknown players are left out.
 */
final readonly class PlayerUsageQuery
{
    /**
     * The team's finished matches with the side the team played on.
     */
    private const string TEAM_MATCHES = <<<'SQL'
        WITH team_matches AS (
            SELECT m.id, CASE WHEN m.home_team_id = :team THEN 'home' ELSE 'away' END AS side
            FROM team_match m
            WHERE (m.home_team_id = :team OR m.away_team_id = :team) AND m.status IN (:finished)
        )
        SQL;

    public function __construct(
        private Connection $connection,
        private PlayerRepository $playerRepository,
        private CurrentClassification $classifications,
    ) {}

    public function forTeam(Team $team): PlayerUsage
    {
        $players = $this->playerRows($team);
        $pairs = $this->doublesRows($team);
        $ids = [
            ...array_keys($players),
            ...array_merge(...array_map(static fn(array $pair): array => [$pair['player1'], $pair['player2']], $pairs)),
        ];
        $entities = $this->players($ids);
        $collator = new \Collator('de_CH');

        $rows = [...self::regularRows($team, $players), ...self::substituteRows($team, $players, $entities, $collator)];
        $season = $team->competition->season;
        $classifications = $this->classifications->ofPlayers(
            array_map(static fn(PlayerUsageRow $row): Player => $row->player, $rows),
            $season,
        );

        return new PlayerUsage(
            array_map(
                static fn(PlayerUsageRow $row): PlayerUsageRow => new PlayerUsageRow(
                    $row->player,
                    $row->regular,
                    $row->matches,
                    $row->singlesWon,
                    $row->singlesLost,
                    ($classifications[$row->player->id->toRfc4122()] ?? null)?->value,
                ),
                $rows,
            ),
            self::pairRows($pairs, $entities, $collator),
        );
    }

    /**
     * @param array<string, array{matches: int, won: int, lost: int}> $players
     *
     * @return list<PlayerUsageRow> in the team's order, also without matches
     */
    private static function regularRows(Team $team, array $players): array
    {
        return array_map(static function (Player $player) use ($players): PlayerUsageRow {
            $usage = $players[$player->id->toRfc4122()] ?? ['matches' => 0, 'won' => 0, 'lost' => 0];

            return new PlayerUsageRow($player, true, $usage['matches'], $usage['won'], $usage['lost']);
        }, $team->players());
    }

    /**
     * @param array<string, array{matches: int, won: int, lost: int}> $players
     * @param array<string, Player> $entities
     *
     * @return list<PlayerUsageRow> most matches first, then by name
     */
    private static function substituteRows(Team $team, array $players, array $entities, \Collator $collator): array
    {
        $regularIds = array_map(static fn(Player $player): string => $player->id->toRfc4122(), $team->players());
        $rows = [];

        foreach ($players as $id => $usage) {
            if (in_array($id, $regularIds, strict: true) || !array_key_exists($id, $entities)) {
                continue;
            }

            $rows[] = new PlayerUsageRow($entities[$id], false, $usage['matches'], $usage['won'], $usage['lost']);
        }

        usort($rows, static function (PlayerUsageRow $a, PlayerUsageRow $b) use ($collator): int {
            if ($a->matches !== $b->matches) {
                return $b->matches <=> $a->matches;
            }

            return (int) $collator->compare($a->player->person->sortName, $b->player->person->sortName);
        });

        return $rows;
    }

    /**
     * @param list<array{player1: string, player2: string, played: int, won: int, lost: int}> $pairs
     * @param array<string, Player> $entities
     *
     * @return list<DoublesPairRow> most doubles first; the two players of a pair by name
     */
    private static function pairRows(array $pairs, array $entities, \Collator $collator): array
    {
        $rows = [];

        foreach ($pairs as $pair) {
            if (!array_key_exists($pair['player1'], $entities) || !array_key_exists($pair['player2'], $entities)) {
                continue;
            }

            $players = [$entities[$pair['player1']], $entities[$pair['player2']]];
            usort(
                $players,
                static fn(Player $a, Player $b): int => (int) $collator->compare(
                    $a->person->sortName,
                    $b->person->sortName,
                ),
            );
            $rows[] = new DoublesPairRow($players[0], $players[1], $pair['played'], $pair['won'], $pair['lost']);
        }

        usort(
            $rows,
            static fn(DoublesPairRow $a, DoublesPairRow $b): int => (
                [$b->played, $b->won, $a->label()] <=> [$a->played, $a->won, $b->label()]
            ),
        );

        return $rows;
    }

    /**
     * @return array<string, array{matches: int, won: int, lost: int}> player id => usage
     */
    private function playerRows(Team $team): array
    {
        $sql = self::TEAM_MATCHES . <<<'SQL'
            , appearances AS (
                SELECT l.player_id, l.match_id
                FROM match_lineup l
                JOIN team_matches tm ON tm.id = l.match_id AND l.side = tm.side
                WHERE l.player_id IS NOT NULL
                UNION
                SELECT gp.player_id, g.match_id
                FROM game_player gp
                JOIN game g ON g.id = gp.game_id
                JOIN team_matches tm ON tm.id = g.match_id AND gp.side = tm.side
                WHERE gp.player_id IS NOT NULL
            ), singles AS (
                SELECT
                    gp.player_id,
                    SUM(CASE WHEN (tm.side = 'home') = (g.home_sets > g.away_sets) THEN 1 ELSE 0 END) AS won,
                    SUM(CASE WHEN (tm.side = 'home') = (g.home_sets > g.away_sets) THEN 0 ELSE 1 END) AS lost
                FROM game g
                JOIN team_matches tm ON tm.id = g.match_id
                JOIN game_player gp ON gp.game_id = g.id AND gp.side = tm.side
                WHERE g.type = :single AND g.status = :played AND gp.player_id IS NOT NULL
                GROUP BY gp.player_id
            )
            SELECT a.player_id, COUNT(DISTINCT a.match_id) AS matches, MAX(s.won) AS won, MAX(s.lost) AS lost
            FROM appearances a
            LEFT JOIN singles s ON s.player_id = a.player_id
            GROUP BY a.player_id
            SQL;
        $rows = [];

        foreach ($this->connection->fetchAllAssociative($sql, ...$this->parameters($team)) as $row) {
            $rows[(string) $row['player_id']] = [
                'matches' => (int) $row['matches'],
                'won' => (int) $row['won'],
                'lost' => (int) $row['lost'],
            ];
        }

        return $rows;
    }

    /**
     * Pairs independent of the order of the two players (smaller id first).
     *
     * @return list<array{player1: string, player2: string, played: int, won: int, lost: int}>
     */
    private function doublesRows(Team $team): array
    {
        $sql = self::TEAM_MATCHES . <<<'SQL'
            SELECT
                LEAST(a.player_id, b.player_id) AS player1,
                GREATEST(a.player_id, b.player_id) AS player2,
                COUNT(*) AS played,
                SUM(CASE WHEN (tm.side = 'home') = (g.home_sets > g.away_sets) THEN 1 ELSE 0 END) AS won,
                SUM(CASE WHEN (tm.side = 'home') = (g.home_sets > g.away_sets) THEN 0 ELSE 1 END) AS lost
            FROM game g
            JOIN team_matches tm ON tm.id = g.match_id
            JOIN game_player a ON a.game_id = g.id AND a.side = tm.side AND a.slot = 1
            JOIN game_player b ON b.game_id = g.id AND b.side = tm.side AND b.slot = 2
            WHERE g.type = :double AND g.status = :played AND a.player_id IS NOT NULL AND b.player_id IS NOT NULL
            GROUP BY 1, 2
            SQL;

        return array_map(
            static fn(array $row): array => [
                'player1' => (string) $row['player1'],
                'player2' => (string) $row['player2'],
                'played' => (int) $row['played'],
                'won' => (int) $row['won'],
                'lost' => (int) $row['lost'],
            ],
            $this->connection->fetchAllAssociative($sql, ...$this->parameters($team)),
        );
    }

    /**
     * @return array{array<string, string|list<string>>, array<string, ArrayParameterType>}
     */
    private function parameters(Team $team): array
    {
        return [
            [
                'team' => $team->id->toRfc4122(),
                'finished' => [MatchStatus::Played->value, MatchStatus::Forfeit->value],
                'single' => GameType::Single->value,
                'double' => GameType::Double->value,
                'played' => GameStatus::Played->value,
            ],
            ['finished' => ArrayParameterType::STRING],
        ];
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, Player> id => player (with person)
     */
    private function players(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $players = [];

        foreach ($this->playerRepository->findWithPerson(array_values(array_unique($ids))) as $player) {
            $players[$player->id->toRfc4122()] = $player;
        }

        return $players;
    }
}
