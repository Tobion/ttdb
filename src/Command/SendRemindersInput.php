<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\Option;

/**
 * Input of {@see SendRemindersCommand}.
 */
final class SendRemindersInput
{
    #[Option(description: 'Only list the reminders that are due, send nothing')]
    public bool $dryRun = false;
}
