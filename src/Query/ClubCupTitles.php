<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\MatchStatus;
use App\Entity\Club;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The cup titles of a club per category (club history): the decided finals its team won.
 */
final readonly class ClubCupTitles
{
    /** The decided cup finals with a team of the club (slot 0 of the last round of the category). */
    private const string CUP_FINALS = <<<'SQL'
        SELECT s.name AS season, s.starts_on, cat.name AS category, cat.sort, m.home_games, m.away_games,
            ht.club_id AS home_club, at.club_id AS away_club
        FROM team_match m
        JOIN competition c ON c.id = m.competition_id
        JOIN season s ON s.id = c.season_id
        JOIN category cat ON cat.id = m.category_id
        JOIN team ht ON ht.id = m.home_team_id
        JOIN team at ON at.id = m.away_team_id
        WHERE c.type = 'cup' AND m.bracket_slot = 0 AND m.status IN (:finished)
            AND (ht.club_id = :club OR at.club_id = :club)
            AND m.cup_round = (SELECT MAX(x.cup_round) FROM team_match x WHERE x.category_id = m.category_id)
        SQL;

    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @return list<array{competition: string, category: string, regional: bool, seasons: list<string>}>
     */
    public function of(Club $club): array
    {
        $titles = [];
        $club = $club->id->toRfc4122();

        foreach ($this->connection->fetchAllAssociative(
            self::CUP_FINALS . ' ORDER BY s.starts_on DESC',
            ['club' => $club, 'finished' => [MatchStatus::Played->value, MatchStatus::Forfeit->value]],
            ['finished' => ArrayParameterType::STRING],
        ) as $row) {
            if ((int) $row['home_games'] === (int) $row['away_games']) {
                continue;
            }

            $winner = (string) (
                (int) $row['home_games'] > (int) $row['away_games'] ? $row['home_club'] : $row['away_club']
            );

            if ($winner !== $club) {
                continue;
            }

            $category = ClubHistoryQuery::shortCategory((string) $row['category']);
            $titles[$category][] = (string) $row['season'];
        }

        ksort($titles);

        return array_values(array_map(
            static fn(string $category, array $seasons): array => [
                'competition' => 'cup',
                'category' => $category,
                'regional' => false,
                'seasons' => $seasons,
            ],
            array_map(strval(...), array_keys($titles)),
            $titles,
        ));
    }
}
