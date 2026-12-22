<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Rating\EloRangeTables;
use App\Entity\Player;
use Doctrine\DBAL\Connection;

/**
 * Loads a player's counted games across all seasons for the career stats (SPEC §2.5): played games (no
 * walkovers, nothing "not played") of finished team matches and published tournament groups, without
 * annulled tournament games; with all players, set scores and – for singles – both ratings at the start of
 * the day.
 */
final readonly class PlayerCareerQuery
{
    public function __construct(
        private Connection $connection,
        private CareerGameDetails $details,
        private EloRangeTables $rangeTables,
    ) {}

    public function stats(Player $player): CareerStats
    {
        $id = $player->id->toRfc4122();
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT g.id, g.match_id, g.tournament_group_id, g.type, g.number, g.home_sets, g.away_sets, gp.side, c.season_id,
                       COALESCE(m.scheduled_at, tg.scheduled_at) AS at, s.starts_on, s.ends_on
                FROM game_player gp
                JOIN game g ON g.id = gp.game_id
                LEFT JOIN team_match m ON m.id = g.match_id
                LEFT JOIN tournament_group tg ON tg.id = g.tournament_group_id
                LEFT JOIN tournament_round r ON r.id = tg.round_id
                JOIN competition c ON c.id = COALESCE(m.competition_id, r.competition_id)
                JOIN season s ON s.id = c.season_id
                WHERE gp.player_id = :player AND g.status = 'played'
                  AND (m.id IS NULL OR m.status IN ('played', 'forfeit'))
                  AND (tg.id IS NULL OR tg.published_at IS NOT NULL)
                  AND NOT EXISTS (
                      SELECT 1 FROM tournament_group_entry ge
                      JOIN tournament_entry e ON e.id = ge.entry_id
                      JOIN game_player x ON x.game_id = g.id AND x.player_id = e.player_id
                      WHERE ge.group_id = tg.id AND ge.status <> 'played'
                  )
                SQL,
            ['player' => $id],
        );

        if ([] === $rows) {
            return new CareerStats([]);
        }

        $gameIds = array_map(static fn(array $row): string => (string) $row['id'], $rows);
        $players = $this->details->players($gameIds);
        $sets = $this->details->sets($gameIds);
        $ratings = $this->details->ratings($id, $players);
        $games = array_map(fn(array $row): CareerGame => $this->game(
            $row,
            $id,
            $players[(string) $row['id']] ?? [],
            $sets[(string) $row['id']] ?? [],
            $ratings,
        ), $rows);

        usort($games, static fn(CareerGame $a, CareerGame $b): int => $a->order <=> $b->order);

        $highest = $this->details->highest($id);

        return new CareerStats(
            $games,
            null === $highest
                ? null
                : [
                    'rating' => $highest['rating'],
                    'day' => $highest['day'],
                    // by the Elo ranges of the season it was reached in, like the career table's last column
                    'classification' => $this->rangeTables
                        ->forYear($highest['startYear'])
                        ->classificationOf($highest['rating']),
                ],
        );
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, list<CareerPerson|null>> $players side => players by slot
     * @param list<array{int, int}> $sets set points (home, away)
     * @param array<string, array<string, int>> $ratings player id => day => rating before the day's games
     */
    private function game(array $row, string $id, array $players, array $sets, array $ratings): CareerGame
    {
        $home = 'home' === $row['side'];
        $startsOn = new \DateTimeImmutable((string) $row['starts_on']);
        $at = null === $row['at']
            ? null
            : new \DateTimeImmutable((string) $row['at'])->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $day = null === $at ? $startsOn : new \DateTimeImmutable($at->format('Y-m-d'));
        $day = min(max($day, $startsOn), new \DateTimeImmutable((string) $row['ends_on']));
        $ownSide = $home ? 'home' : 'away';
        $opponentSide = $home ? 'away' : 'home';
        $opponents = $players[$opponentSide] ?? [];
        $partner =
            array_values(array_filter(
                $players[$ownSide] ?? [],
                static fn(?CareerPerson $person): bool => $person?->id !== $id,
            ))[0] ?? null;
        $doubles = 'double' === $row['type'];
        $opponent = $opponents[0] ?? null;
        $dayKey = $day->format('Y-m-d');
        return new CareerGame(
            (string) $row['season_id'],
            $day,
            sprintf('%s|%s|%03d', $dayKey, $at?->format('H:i') ?? '', (int) $row['number']),
            $doubles,
            (int) ($home ? $row['home_sets'] : $row['away_sets']),
            (int) ($home ? $row['away_sets'] : $row['home_sets']),
            array_map(static fn(array $set): array => $home ? $set : [$set[1], $set[0]], $sets),
            $opponents,
            $partner,
            $doubles ? null : $ratings[$id][$dayKey] ?? null,
            $doubles || null === $opponent ? null : $ratings[$opponent->id][$dayKey] ?? null,
            null === $row['match_id'] ? null : (string) $row['match_id'],
            null === $row['tournament_group_id'] ? null : (string) $row['tournament_group_id'],
            null !== $row['match_id'] && !$home,
        );
    }
}
