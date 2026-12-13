<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

/**
 * Input of {@see LegacyImportCommand}.
 */
final class LegacyImportInput
{
    #[Argument(description: 'Start year of the season, e.g. 2025 for 2025/26')]
    public int $season;

    #[Option(description: 'Slug of the region whose old app the season is from (SPEC §2.9)')]
    public string $region = 'zh';

    #[Option(
        description: 'Legacy database (default legacy_<yy><yy+1> for zh, e.g. legacy_2526, else legacy_<region><yy><yy+1>, e.g. legacy_be1314)',
    )]
    public ?string $database = null;

    #[Option(description: 'Show what would be imported, then roll back')]
    public bool $dryRun = false;
}
