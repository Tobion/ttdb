<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Audit\AuditListener;
use App\Domain\Rating\RatingTrigger;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Imports one legacy season (PLAN M16) in one transaction: season, clubs, venues, officials, players, league,
 * cup, ranking tournament and club admin accounts. Repeatable: a season created by an earlier import is
 * replaced (its seasonal data removed and imported again), lasting records are updated. A season that was
 * not created by the import is never touched. Changes are not recorded in the audit log.
 */
final readonly class LegacyImporter
{
    public function __construct(
        private LegacySeason $season,
        private ClubImport $clubs,
        private PlayerImport $players,
        private LeagueImport $league,
        private CupImport $cup,
        private TournamentImport $tournament,
        private AccountImport $accounts,
        private AuditListener $audit,
        private EntityManagerInterface $entityManager,
        private RatingTrigger $ratings,
    ) {}

    /**
     * @param int $startYear e.g. 2025 for the season 2025/26
     *
     * @throws LegacyDataProblem if the season exists but was not created by the import
     */
    public function import(int $startYear, LegacySource $source): ImportReport
    {
        // One rating recalculation after the commit instead of one per flush.
        return $this->ratings->deferred(fn(): ImportReport => $this->run(
            $startYear,
            $source,
            static fn(Connection $connection) => $connection->commit(),
        ));
    }

    /**
     * Like {@see import()}, but everything is rolled back at the end: the report shows what would be imported.
     */
    public function dryRun(int $startYear, LegacySource $source): ImportReport
    {
        return $this->ratings->deferred(fn(): ImportReport => $this->run(
            $startYear,
            $source,
            function (Connection $connection): void {
                $connection->rollBack();
                $this->entityManager->clear();
            },
        ));
    }

    /**
     * @param \Closure(Connection): void $finish ends the transaction
     */
    private function run(int $startYear, LegacySource $source, \Closure $finish): ImportReport
    {
        $report = new ImportReport();
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $this->audit->withoutAudit(function () use ($startYear, $source, $report): void {
                $import = new SeasonImport($source, $this->season->prepare($startYear, $report), $report);
                $this->clubs->import($import);
                $this->players->import($import);
                $this->league->import($import);
                $this->cup->import($import);
                $this->tournament->import($import);
                $this->accounts->import($import);
                $this->season->updateCurrent($import->season, $report);
            });
        } catch (\Throwable $exception) {
            $connection->rollBack();
            $this->entityManager->clear();

            throw $exception;
        }

        $finish($connection);

        return $report;
    }
}
