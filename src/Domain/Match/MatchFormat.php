<?php

declare(strict_types=1);

namespace App\Domain\Match;

/**
 * Format of a team match: lineup positions, order of the games, best of 5 sets. The storage is
 * format-agnostic (games reference their players); the format drives the entry form and validation.
 */
enum MatchFormat: string
{
    /**
     * League (WR 14.1): 3 vs 3, 9 singles + 1 doubles. The doubles is game 7 and its players are chosen
     * freely (they need not be among A–C / X–Z, SPEC §2.2).
     */
    case League3v3 = 'league_3v3';

    /**
     * Team cup (WR 22): 2 vs 2, 4 singles + 1 doubles formed by the two players (A+B vs Y+Z).
     */
    case Cup2v2 = 'cup_2v2';

    /** Individual tournaments (SPEC §2.3): one player against one, a single game. */
    case Single = 'single';

    public const int SETS_TO_WIN = 3;

    /**
     * Balls of a walkover in the totals (SPEC §2.2): won 11:0 in every set ({@see SetScore::POINTS_TO_WIN} ×
     * {@see self::SETS_TO_WIN}), like the sets (3:0). The STT example counts "(wo)" as 3:0 sets and 33:0 balls
     * (310:232).
     */
    public const int WALKOVER_BALLS = 33;

    /**
     * @return list<string>
     */
    public function positions(Side $side): array
    {
        return match ([$this, $side]) {
            [self::League3v3, Side::Home] => ['A', 'B', 'C'],
            [self::League3v3, Side::Away] => ['X', 'Y', 'Z'],
            [self::Cup2v2, Side::Home] => ['A', 'B'],
            [self::Cup2v2, Side::Away] => ['Y', 'Z'],
            [self::Single, Side::Home] => ['A'],
            [self::Single, Side::Away] => ['X'],
        };
    }

    /**
     * @return list<GameDefinition>
     */
    public function games(): array
    {
        $pairings = match ($this) {
            self::League3v3 => ['A-X', 'B-Y', 'C-Z', 'B-X', 'A-Z', 'C-Y', 'Doppel', 'B-Z', 'C-X', 'A-Y'],
            self::Cup2v2 => ['A-Y', 'B-Z', 'A+B-Y+Z', 'A-Z', 'B-Y'],
            self::Single => ['A-X'],
        };

        return array_map(self::definition(...), array_keys($pairings), $pairings);
    }

    public function maxGamesWon(): int
    {
        return count($this->games());
    }

    private static function definition(int $index, string $pairing): GameDefinition
    {
        if ('Doppel' === $pairing) {
            return new GameDefinition($index + 1, GameType::Double, 'Doppel', [], []);
        }

        [$home, $away] = explode('-', $pairing);
        $homePositions = explode('+', $home);
        $type = 2 === count($homePositions) ? GameType::Double : GameType::Single;

        return new GameDefinition(
            $index + 1,
            $type,
            GameType::Double === $type ? 'Doppel' : $pairing,
            $homePositions,
            explode('+', $away),
        );
    }
}
