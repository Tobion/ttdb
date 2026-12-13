<?php

declare(strict_types=1);

namespace App\Domain\Season;

use App\Entity\Season;
use App\Repository\SeasonRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Switches the current season of a region (SPEC §2.9: one per region). Two flushes in one transaction are needed
 * because the partial unique index "season_single_current" allows only one current season per region at any time.
 */
final readonly class CurrentSeason
{
    public function __construct(
        private SeasonRepository $seasons,
        private EntityManagerInterface $entityManager,
    ) {}

    public function switchTo(Season $season): void
    {
        $this->entityManager->wrapInTransaction(function () use ($season): void {
            $previous = $this->seasons->findCurrentOf($season->region);

            if ($previous === $season) {
                return;
            }

            if (null !== $previous) {
                $previous->markCurrent(false);
                $this->entityManager->flush();
            }

            $season->markCurrent(true);
            $this->entityManager->flush();
        });
    }
}
