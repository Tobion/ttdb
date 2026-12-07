<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

/**
 * A team as the round robin generator sees it.
 */
final readonly class ScheduleTeam
{
    public function __construct(
        public string $id,
        /** Teams of the same club play each other first. */
        public string $club,
        /** 1 = strongest. */
        public int $seed,
    ) {}
}
