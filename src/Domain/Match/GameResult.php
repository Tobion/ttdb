<?php

declare(strict_types=1);

namespace App\Domain\Match;

/**
 * Result of one game (Einzel or Doppel), best of N sets (5 in all formats: 3 sets to win).
 * Either with ball points per set, with the set score only (e.g. 3:1, ball points unknown), as walkover
 * (3:0 sets, no ball points) or not played.
 */
final readonly class GameResult
{
    /**
     * @param list<SetScore> $sets empty if ball points are unknown
     */
    private function __construct(
        public GameStatus $status,
        public int $homeSets,
        public int $awaySets,
        public array $sets,
    ) {}

    /**
     * @param list<SetScore> $sets
     *
     * @throws InvalidScore
     */
    public static function fromSets(array $sets, int $setsToWin): self
    {
        $won = [Side::Home->value => 0, Side::Away->value => 0];

        foreach ($sets as $index => $set) {
            if (max($won) === $setsToWin) {
                throw new InvalidScore('score.game.set_after_end', ['%set%' => $index + 1]);
            }

            ++$won[$set->winner->value];
        }

        if (max($won) !== $setsToWin) {
            throw new InvalidScore('score.game.incomplete', ['%sets%' => $setsToWin]);
        }

        return new self(GameStatus::Played, $won[Side::Home->value], $won[Side::Away->value], $sets);
    }

    /**
     * @throws InvalidScore
     */
    public static function fromSetCount(int $homeSets, int $awaySets, int $setsToWin): self
    {
        $valid =
            $homeSets >= 0
            && $awaySets >= 0
            && max($homeSets, $awaySets) === $setsToWin
            && min($homeSets, $awaySets) < $setsToWin;

        if (!$valid) {
            throw new InvalidScore('score.game.invalid_set_count', ['%score%' => $homeSets . ':' . $awaySets]);
        }

        return new self(GameStatus::Played, $homeSets, $awaySets, []);
    }

    public static function walkover(Side $winner, int $setsToWin): self
    {
        return (
            Side::Home === $winner
                ? new self(GameStatus::Walkover, $setsToWin, 0, [])
                : new self(GameStatus::Walkover, 0, $setsToWin, [])
        );
    }

    public static function notPlayed(): self
    {
        return new self(GameStatus::NotPlayed, 0, 0, []);
    }

    public function winner(): ?Side
    {
        return match (true) {
            $this->homeSets > $this->awaySets => Side::Home,
            $this->awaySets > $this->homeSets => Side::Away,
            default => null,
        };
    }

    public function setsOf(Side $side): int
    {
        return Side::Home === $side ? $this->homeSets : $this->awaySets;
    }

    public function ballsOf(Side $side): int
    {
        return array_sum(array_map(static fn(SetScore $set): int => $set->points($side), $this->sets));
    }
}
