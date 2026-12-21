<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\Option;

/**
 * Input of {@see MergeCaptainDuplicatesCommand}.
 */
final class MergeCaptainDuplicatesInput
{
    #[Option(description: 'Only list the duplicates, change nothing')]
    public bool $dryRun = false;
}
