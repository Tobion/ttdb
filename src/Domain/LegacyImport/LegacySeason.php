<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Entity\Season;
use App\Repository\LegacyImportKeyRepository;
use App\Repository\SeasonRepository;
use Doctrine\ORM\EntityManagerInterface;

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
    ) {}

    /**
     * @param int $startYear e.g. 2025 for the season 2025/26
     *
     * @throws LegacyDataProblem if the season exists but was not created by the import
     */
    public function prepare(int $startYear, ImportReport $report): Season
    {
        $key = sprintf('season:%d', $startYear);
        $slug = sprintf('%d-%02d', $startYear, ($startYear + 1) % 100);
        $existing = $this->seasons->findOneBy(['slug' => $slug]);

        if (null === $existing) {
            $season = new Season(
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
}
