<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Season\CurrentSeason;
use App\Entity\Region;
use App\Entity\Season;
use App\Repository\LegacyImportKeyRepository;
use App\Repository\SeasonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The season a legacy import writes into (PLAN M16): created on the first import, emptied of its seasonal data
 * on a repeated one. A season that was not created by the import is never touched.
 */
final readonly class LegacySeason
{
    public function __construct(
        private SeasonRepository $seasons,
        private LegacyImportKeyRepository $keys,
        private SeasonDataRemover $remover,
        private EntityManagerInterface $entityManager,
        private CurrentSeason $currentSeason,
        private ClockInterface $clock,
    ) {}

    /**
     * @param int $startYear e.g. 2025 for the season 2025/26
     *
     * @throws LegacyDataProblem if the season exists but was not created by the import
     */
    public function prepare(Region $region, int $startYear, ImportReport $report): Season
    {
        $key = SeasonImport::regionKey($region, sprintf('season:%d', $startYear));
        $slug = Season::slugOf($region, $startYear);
        $existing = $this->seasons->findOneBy(['slug' => $slug]);

        if (null === $existing) {
            $season = new Season(
                $region,
                $startYear,
                new \DateTimeImmutable(sprintf('%d-08-01', $startYear)),
                new \DateTimeImmutable(sprintf('%d-05-31', $startYear + 1)),
            );
            $this->entityManager->persist($season);
            $this->entityManager->flush();
            $this->keys->remember($key, $season->id);

            return $season;
        }

        if (null === $this->keys->entityId($key)) {
            throw new LegacyDataProblem(sprintf(
                'The season %s exists and was not created by the import – not touched.',
                $existing->name,
            ));
        }

        $this->remover->remove($existing);
        $report->note(sprintf('Season %s imported before: its seasonal data was replaced.', $existing->name));

        return $this->seasons->findOneBy(['slug' => $slug]) ?? throw new \LogicException('The season disappeared.');
    }

    /**
     * The current season of the region after importing a season: without a current season (a fresh database) the
     * newest one; a current season the import created moves on to a newer imported one (importing 2024, 2025, 2026
     * in a row ends with 2026 current). A current season created in the app is never changed by the import, and a
     * season that is over never becomes current (e.g. the old seasons of a region no longer playing).
     */
    public function updateCurrent(Season $imported, ImportReport $report): void
    {
        $current = $this->seasons->findCurrentOf($imported->region);
        $target = match (true) {
            null === $current => $this->seasons->findOneBy(['region' => $imported->region], ['startsOn' => 'DESC']),
            $imported->startsOn > $current->startsOn && $this->createdByImport($current) => $imported,
            default => null,
        };

        if (null !== $target && $target->endsOn < $this->clock->now()->setTime(hour: 0, minute: 0)) {
            $report->note(sprintf('%s is over: not marked as the current season.', $target->name));

            return;
        }

        if (null !== $target && $target !== $current) {
            $this->currentSeason->switchTo($target);
            $report->note(sprintf('%s marked as the current season.', $target->name));
        }
    }

    private function createdByImport(Season $season): bool
    {
        return $season->id->equals($this->keys->entityId(SeasonImport::regionKey(
            $season->region,
            sprintf('season:%d', $season->startYear),
        )));
    }
}
