<?php

declare(strict_types=1);

namespace App\Query;

/**
 * A player's record over a whole season, all competitions together (player page): singles and doubles won and
 * lost, and the opponents' average classification (at the match date; unknown or unclassified opponents left
 * out) – walkovers and annulled games excluded.
 */
final class SeasonRecord
{
    public private(set) int $singlesWon = 0;
    public private(set) int $singlesLost = 0;
    public private(set) int $doublesWon = 0;
    public private(set) int $doublesLost = 0;

    /** @var list<int> classifications of the singles opponents */
    private array $singlesOpponents = [];

    /** @var list<int> classifications of the doubles opponents (both of each pair) */
    private array $doublesOpponents = [];

    /**
     * @param list<PlayerGameRow> $games
     */
    public function __construct(array $games)
    {
        foreach ($games as $row) {
            if (!$row->counts()) {
                continue;
            }

            match (true) {
                $row->doubles && $row->won => ++$this->doublesWon,
                $row->doubles => ++$this->doublesLost,
                $row->won => ++$this->singlesWon,
                default => ++$this->singlesLost,
            };

            $classifications = array_values(array_filter(
                array_map(static fn(array $opponent): ?int => $opponent['classification'], $row->opponents),
                static fn(?int $classification): bool => null !== $classification,
            ));

            if ($row->doubles) {
                $this->doublesOpponents = [...$this->doublesOpponents, ...$classifications];

                continue;
            }

            $this->singlesOpponents = [...$this->singlesOpponents, ...$classifications];
        }
    }

    /**
     * @return int|null percentage of singles won, null without singles
     */
    public function singlesWinRate(): ?int
    {
        return self::rate($this->singlesWon, $this->singlesLost);
    }

    /**
     * @return int|null percentage of doubles won, null without doubles
     */
    public function doublesWinRate(): ?int
    {
        return self::rate($this->doublesWon, $this->doublesLost);
    }

    /**
     * @return float|null the singles opponents' average classification, null without classified opponents
     */
    public function singlesOpponentAverage(): ?float
    {
        return self::average($this->singlesOpponents);
    }

    /**
     * @return float|null the doubles opponents' average classification, null without classified opponents
     */
    public function doublesOpponentAverage(): ?float
    {
        return self::average($this->doublesOpponents);
    }

    /**
     * @param list<int> $values
     */
    private static function average(array $values): ?float
    {
        return [] === $values ? null : array_sum($values) / count($values);
    }

    private static function rate(int $won, int $lost): ?int
    {
        return 0 === ($won + $lost) ? null : (int) round((100 * $won) / ($won + $lost));
    }
}
