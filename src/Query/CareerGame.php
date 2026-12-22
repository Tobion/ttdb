<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Rating\Elo;

/**
 * A counted game of a player (played, not annulled) from the player's side, for the career stats.
 */
final readonly class CareerGame
{
    /**
     * @param list<array{int, int}> $sets set points (own, opponent), empty when only the set count is known
     * @param list<CareerPerson|null> $opponents null = unknown player
     */
    public function __construct(
        public string $season,
        public \DateTimeImmutable $day,
        /** sort key within the career: scheduled time and game number */
        public string $order,
        public bool $doubles,
        public int $ownSets,
        public int $opponentSets,
        public array $sets,
        public array $opponents,
        public ?CareerPerson $partner,
        /** both players' ratings at the start of the day (rated singles only) */
        public ?int $ownRating,
        public ?int $opponentRating,
        /** the team match, or for a tournament game the group */
        public ?string $matchId = null,
        public ?string $groupId = null,
        /** played on the away side of the team match (at the opponent's venue) */
        public bool $away = false,
    ) {}

    public function won(): bool
    {
        return $this->ownSets > $this->opponentSets;
    }

    /**
     * The Elo points the player won (positive) or lost in this game: the same per-game term the rating
     * replay sums up per day (both ratings at the start of the day); null if not rated (doubles, walkovers).
     */
    public function eloChange(): ?float
    {
        if (null === $this->ownRating || null === $this->opponentRating || $this->doubles) {
            return null;
        }

        return $this->won()
            ? Elo::gain($this->ownRating, $this->opponentRating)
            : -Elo::gain($this->opponentRating, $this->ownRating);
    }

    public function opponent(): ?CareerPerson
    {
        return $this->opponents[0] ?? null;
    }

    public function rated(): bool
    {
        return !$this->doubles && null !== $this->ownRating && null !== $this->opponentRating;
    }

    /**
     * Decided in the last possible set (3:2 or 2:3).
     */
    public function deciding(): bool
    {
        return 3 === max($this->ownSets, $this->opponentSets) && 2 === min($this->ownSets, $this->opponentSets);
    }

    /**
     * Won after being behind in sets at some point (needs the set scores).
     */
    public function comeback(): bool
    {
        if (!$this->won()) {
            return false;
        }

        $balance = 0;

        foreach ($this->sets as [$own, $opponent]) {
            $balance += $own > $opponent ? 1 : -1;

            if ($balance < 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * "11:9 9:11 17:15" from the player's side.
     */
    public function setScores(): string
    {
        return implode(' ', array_map(static fn(array $set): string => $set[0] . ':' . $set[1], $this->sets));
    }
}
