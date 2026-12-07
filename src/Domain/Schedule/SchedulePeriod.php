<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Entity\BlockedDate;

/**
 * A half of the league season (Vorrunde or Rückrunde) with the season's blocked dates.
 */
final readonly class SchedulePeriod
{
    /**
     * @param list<BlockedDate> $blockedDates
     */
    public function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $to,
        public array $blockedDates = [],
    ) {}

    /**
     * The day lies in the period and is not blocked.
     */
    public function allows(\DateTimeImmutable $day): bool
    {
        $day = $day->setTime(hour: 0, minute: 0);

        return (
            $day >= $this->from->setTime(hour: 0, minute: 0)
            && $day <= $this->to->setTime(hour: 0, minute: 0)
            && !$this->isBlocked($day)
        );
    }

    public function contains(\DateTimeImmutable $day): bool
    {
        $day = $day->setTime(hour: 0, minute: 0);

        return $day >= $this->from->setTime(hour: 0, minute: 0) && $day <= $this->to->setTime(hour: 0, minute: 0);
    }

    public function isBlocked(\DateTimeImmutable $day): bool
    {
        return array_any($this->blockedDates, static fn(BlockedDate $blocked): bool => $blocked->contains($day));
    }

    /**
     * @return list<\DateTimeImmutable> the Mondays of the weeks of the period
     */
    public function weeks(): array
    {
        $weeks = [];

        for (
            $monday = $this->from->setTime(hour: 0, minute: 0)->modify('monday this week');
            $monday <= $this->to;
            $monday = $monday->modify('+1 week')
        ) {
            $weeks[] = $monday;
        }

        return $weeks;
    }
}
