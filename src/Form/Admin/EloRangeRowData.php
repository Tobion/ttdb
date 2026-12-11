<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * One classification of {@see EloRangesData}.
 */
final class EloRangeRowData
{
    public int $classification = 1;

    #[Assert\PositiveOrZero]
    public ?int $minElo = null;

    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    public ?int $startingElo = null;

    public static function of(int $classification, ?int $minElo, int $startingElo): self
    {
        $row = new self();
        $row->classification = $classification;
        $row->minElo = $minElo;
        $row->startingElo = $startingElo;

        return $row;
    }
}
