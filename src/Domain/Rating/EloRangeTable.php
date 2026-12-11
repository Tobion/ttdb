<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use App\Entity\EloRange;

/**
 * A season's Elo ranges (SPEC §2.5): per classification the lowest Elo and the starting Elo.
 */
final readonly class EloRangeTable
{
    /**
     * The STT men's table of season 2026/27 (D1 = 1 … A22 = 22): classification => [min Elo, starting Elo].
     * D1 has no minimum; its starting Elo is 600 as for new D1 players in STT.
     */
    public const array STT_2026_27 = [
        1 => [null, 600],
        2 => [630, 665],
        3 => [700, 740],
        4 => [780, 820],
        5 => [860, 895],
        6 => [930, 960],
        7 => [990, 1020],
        8 => [1050, 1075],
        9 => [1100, 1125],
        10 => [1150, 1175],
        11 => [1200, 1220],
        12 => [1240, 1260],
        13 => [1280, 1300],
        14 => [1320, 1340],
        15 => [1360, 1393],
        16 => [1426, 1454],
        17 => [1482, 1517],
        18 => [1553, 1623],
        19 => [1693, 1735],
        20 => [1777, 1827],
        21 => [1877, 1927],
        22 => [1977, 2027],
    ];

    /**
     * @param array<int, array{?int, int}> $rows classification => [min Elo, starting Elo], ascending
     */
    public function __construct(
        public array $rows,
    ) {
        if ([] === $rows) {
            throw new \InvalidArgumentException('An Elo range table needs at least one classification.');
        }
    }

    public static function stt(): self
    {
        return new self(self::STT_2026_27);
    }

    /**
     * @param list<EloRange> $ranges
     */
    public static function of(array $ranges): self
    {
        $rows = [];

        foreach ($ranges as $range) {
            $rows[$range->classification] = [$range->minElo, $range->startingElo];
        }

        ksort($rows);

        return new self($rows);
    }

    /**
     * The starting Elo of the classification; a classification missing in the table uses the nearest
     * lower one (or the lowest one).
     */
    public function startingElo(int $classification): int
    {
        $starting = null;

        foreach ($this->rows as $value => [, $start]) {
            if ($value > $classification && null !== $starting) {
                break;
            }

            $starting = $start;
        }

        return (int) $starting;
    }

    /**
     * The Elo range of a classification of the table: [min, max], null where open-ended.
     *
     * @return array{?int, ?int}
     */
    public function range(int $classification): array
    {
        $values = array_keys($this->rows);
        $index = array_search($classification, $values, strict: true);

        if (false === $index) {
            return [null, null];
        }

        $next = $values[$index + 1] ?? null;

        return [
            $this->rows[$classification][0],
            null === $next || null === $this->rows[$next][0] ? null : $this->rows[$next][0] - 1,
        ];
    }

    /**
     * The classification of a (rounded) rating: the highest whose minimum it reaches.
     */
    public function classificationOf(int $rating): int
    {
        $result = $this->lowest();

        foreach ($this->rows as $value => [$min]) {
            if (!(null === $min || $rating >= $min)) {
                continue;
            }

            $result = $value;
        }

        return $result;
    }

    public function lowest(): int
    {
        return array_key_first($this->rows) ?? throw new \LogicException('Empty table.');
    }
}
