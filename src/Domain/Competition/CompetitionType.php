<?php

declare(strict_types=1);

namespace App\Domain\Competition;

use App\Domain\Match\MatchFormat;

enum CompetitionType: string
{
    /** Team championship (Mannschaftsmeisterschaft): categories with groups, double round robin. */
    case League = 'league';

    /** Team cup (Mannschaftscup): categories A/B, knockout bracket. */
    case Cup = 'cup';

    /** Individual tournament (e.g. Ranglistenturnier): rounds of player groups (SPEC §2.3). */
    case Tournament = 'tournament';

    /**
     * Clubs register teams (league, cup); tournament entries are players.
     */
    public function hasTeams(): bool
    {
        return self::Tournament !== $this;
    }

    /**
     * Display order: league, cup, tournament.
     */
    public function order(): int
    {
        return match ($this) {
            self::League => 0,
            self::Cup => 1,
            self::Tournament => 2,
        };
    }

    public function defaultFormat(): MatchFormat
    {
        return match ($this) {
            self::League => MatchFormat::League3v3,
            self::Cup => MatchFormat::Cup2v2,
            self::Tournament => MatchFormat::Single,
        };
    }
}
