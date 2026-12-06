<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

/**
 * One VEVENT of an iCalendar feed.
 */
final readonly class CalendarEvent
{
    public function __construct(
        /** Stable across changes (the match UUID), so a reschedule updates the entry. */
        public string $uid,
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
        public string $summary,
        public ?string $location = null,
        public ?string $description = null,
        public ?string $url = null,
        public bool $cancelled = false,
    ) {}
}
