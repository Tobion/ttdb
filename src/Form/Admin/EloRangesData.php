<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Rating\EloRangeTable;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A season's Elo range table (SPEC §2.5) for the admin form: per classification the minimum and starting Elo.
 */
final class EloRangesData
{
    /** @var list<EloRangeRowData> */
    #[Assert\Valid]
    public array $rows = [];

    public static function of(EloRangeTable $table): self
    {
        $data = new self();

        foreach ($table->rows as $classification => [$min, $starting]) {
            $data->rows[] = EloRangeRowData::of($classification, $min, $starting);
        }

        return $data;
    }

    /**
     * Only the lowest classification may go without a minimum; the minimums rise and every starting Elo lies
     * within its range.
     */
    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        $previousMin = null;

        foreach ($this->rows as $index => $row) {
            if (null === $row->minElo) {
                if (0 !== $index) {
                    $context
                        ->buildViolation('elo_range.min_required')
                        ->setTranslationDomain('admin')
                        ->atPath(sprintf('rows[%d].minElo', $index))
                        ->addViolation();
                }

                continue;
            }

            if (null !== $previousMin && $row->minElo <= $previousMin) {
                $context
                    ->buildViolation('elo_range.min_rising')
                    ->setTranslationDomain('admin')
                    ->atPath(sprintf('rows[%d].minElo', $index))
                    ->addViolation();
            }

            $next = $this->rows[$index + 1]->minElo ?? null;

            if (
                null !== $row->startingElo
                && ($row->startingElo < $row->minElo || null !== $next && $row->startingElo >= $next)
            ) {
                $context
                    ->buildViolation('elo_range.starting_in_range')
                    ->setTranslationDomain('admin')
                    ->atPath(sprintf('rows[%d].startingElo', $index))
                    ->addViolation();
            }

            $previousMin = $row->minElo;
        }
    }

    public function toTable(): EloRangeTable
    {
        $rows = [];

        foreach ($this->rows as $row) {
            $rows[$row->classification] = [$row->minElo, (int) $row->startingElo];
        }

        return new EloRangeTable($rows);
    }
}
