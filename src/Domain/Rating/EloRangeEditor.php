<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use App\Entity\EloRange;
use App\Entity\Season;
use App\Repository\EloRangeRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Saves a season's own Elo range table (SPEC §2.5); later seasons without a table of their own inherit it.
 */
final readonly class EloRangeEditor
{
    public function __construct(
        private EloRangeRepository $ranges,
        private EntityManagerInterface $entityManager,
    ) {}

    public function save(Season $season, EloRangeTable $table): void
    {
        $existing = [];

        foreach ($this->ranges->findOfSeason($season) as $range) {
            $existing[$range->classification] = $range;
        }

        foreach ($table->rows as $classification => [$min, $starting]) {
            if (array_key_exists($classification, $existing)) {
                $existing[$classification]->change($min, $starting);
                unset($existing[$classification]);

                continue;
            }

            $this->entityManager->persist(new EloRange($season, $classification, $min, $starting));
        }

        foreach ($existing as $range) {
            $this->entityManager->remove($range);
        }

        $this->entityManager->flush();
    }
}
