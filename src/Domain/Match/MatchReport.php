<?php

declare(strict_types=1);

namespace App\Domain\Match;

use App\Entity\Player;

/**
 * The content of a match report: who played (null = "Unbekannter Spieler"; a missing position or doubles
 * player = nobody played, "nicht angetreten") and the game results.
 */
final readonly class MatchReport
{
    /**
     * @param array<string, Player|null> $lineup singles position (A, B, C, X, Y, Z) => player; positions
     *                                          where nobody played are missing
     * @param array{home: list<Player|null>, away: list<Player|null>} $doubles freely chosen doubles players
     *                                                                         (league); fewer than two =
     *                                                                         nobody played
     * @param array<int, GameResult> $games game number => result
     */
    public function __construct(
        public array $lineup,
        public array $doubles,
        public array $games,
        public ?string $remarks = null,
        /** when the match was actually played (null: keep the scheduled date) */
        public ?\DateTimeImmutable $playedAt = null,
        /** the team that did not turn up (WR 31.1): no lineup and games, all games for the opponent */
        public ?Forfeit $noShow = null,
    ) {}

    public static function noShow(Forfeit $team, ?string $remarks, ?\DateTimeImmutable $playedAt): self
    {
        return new self([], ['home' => [], 'away' => []], [], $remarks, $playedAt, $team);
    }
}
