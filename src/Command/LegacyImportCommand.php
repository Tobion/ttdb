<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\LegacyImport\LegacyImporter;
use App\Domain\LegacyImport\MariaDbLegacySource;
use App\Repository\RegionRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\MapInput;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Imports a season of the old app from its database, loaded with `make legacy-load` (PLAN M16). Repeatable:
 * a season imported before is replaced.
 */
#[AsCommand(name: 'app:legacy:import', description: 'Import a season of the old app (legacy data, PLAN M16)')]
final readonly class LegacyImportCommand
{
    public function __construct(
        private LegacyImporter $importer,
        private RegionRepository $regions,
        #[Autowire(env: 'LEGACY_DATABASE_URL')]
        private string $legacyDatabaseUrl,
    ) {}

    public function __invoke(SymfonyStyle $io, #[MapInput] LegacyImportInput $input): int
    {
        $season = $input->season;
        $region = $this->regions->findOneBySlug($input->region);

        if (null === $region) {
            $io->error(sprintf('There is no region "%s" – create it in the admin first.', $input->region));

            return Command::FAILURE;
        }

        $database = $input->database ?? sprintf(
            'legacy_%s%02d%02d',
            'zh' === $region->slug ? '' : $region->slug,
            $season % 100,
            ($season + 1) % 100,
        );
        $io->title(sprintf(
            'Legacy season %s %d/%02d from %s%s',
            $region->shortName,
            $season,
            ($season + 1) % 100,
            $database,
            $input->dryRun ? ' (dry run)' : '',
        ));
        $source = new MariaDbLegacySource($this->legacyDatabaseUrl, $database);
        $report = $input->dryRun
            ? $this->importer->dryRun($region, $season, $source)
            : $this->importer->import($region, $season, $source);

        $io->table(
            ['Records', 'Count'],
            array_map(
                static fn(string $kind, int $count): array => [$kind, (string) $count],
                array_keys($report->counts),
                $report->counts,
            ),
        );

        if ([] !== $report->notes) {
            $io->section(sprintf('Notes (%d)', count($report->notes)));
            $io->listing($report->notes);
        }

        $io->success($input->dryRun ? 'Dry run – nothing was saved.' : 'Imported.');

        return Command::SUCCESS;
    }
}
