<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

/**
 * A schedule step that cannot be done; the reason is a key of the "admin" translation domain
 * (`schedule.impossible_reason.<reason>`) for the TK, the message stays English for logs.
 */
final class ScheduleImpossible extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }
}
