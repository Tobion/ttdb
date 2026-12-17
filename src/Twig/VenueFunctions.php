<?php

declare(strict_types=1);

namespace App\Twig;

use Psr\Clock\ClockInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class VenueFunctions
{
    public function __construct(
        private ClockInterface $clock,
    ) {}

    /**
     * Whether a date is today or later: the way to the venue (map link) is only of use then.
     */
    #[AsTwigFunction('is_today_or_later')]
    public function isTodayOrLater(?\DateTimeInterface $at): bool
    {
        if (null === $at) {
            return false;
        }

        $today = $this->clock->now()->setTime(0, 0);

        return \DateTimeImmutable::createFromInterface($at)->setTimezone($today->getTimezone()) >= $today;
    }
}
