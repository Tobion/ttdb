<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\Option;

/**
 * Input of {@see MergePlayerDuplicatesCommand}.
 */
final class MergePlayerDuplicatesInput
{
    #[Option(description: 'Only list the duplicates, change nothing')]
    public bool $dryRun = false;
}
