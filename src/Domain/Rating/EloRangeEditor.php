<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use App\Entity\EloRange;
use App\Repository\EloRangeRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Saves a season year's own Elo range table (SPEC §2.5, §2.9: for all regions); later years without a table of
 * their own inherit it.
 */
final readonly class EloRangeEditor
{
    public function __construct(
        private EloRangeRepository $ranges,
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * Saves the table of a season year (all regions' seasons starting in it, SPEC §2.9).
     */
    public function save(int $startYear, EloRangeTable $table): void
    {
        $existing = [];

        foreach ($this->ranges->findOfYear($startYear) as $range) {
            $existing[$range->classification] = $range;
        }

        foreach ($table->rows as $classification => [$min, $starting]) {
            if (array_key_exists($classification, $existing)) {
                $existing[$classification]->change($min, $starting);
                unset($existing[$classification]);

                continue;
            }

            $this->entityManager->persist(new EloRange($startYear, $classification, $min, $starting));
        }

        foreach ($existing as $range) {
            $this->entityManager->remove($range);
        }

        $this->entityManager->flush();
    }
}
