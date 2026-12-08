<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * The rounds of the ranking tournament evenings of a legacy season. The old app numbered the evenings by hand
 * (blocks of 10 or 20 per round, varying by season), so the round follows from the dates instead: rounds are
 * about two months apart, a gap of more than three weeks starts the next one. Periods beyond the last round
 * are put into it. An evening without date belongs to the round of the evening numbered before it.
 */
final readonly class EveningRounds
{
    private const string GAP = '+3 weeks';

    /** @var array<int, int> event number => round number (in event number order) */
    public array $roundOf;

    /** Number of periods found (more than the rounds if the dates are spread too far). */
    public int $periods;

    /**
     * @param array<int, ?\DateTimeImmutable> $dates start by event number
     */
    public function __construct(array $dates, int $rounds)
    {
        $dated = array_map(static fn(\DateTimeImmutable $date): \DateTimeImmutable => $date->setTime(
            hour: 0,
            minute: 0,
        ), array_filter($dates));
        asort($dated);
        $byDate = [];
        $periods = 0;
        $last = null;

        foreach ($dated as $event => $date) {
            if (null === $last || $date > $last->modify(self::GAP)) {
                ++$periods;
            }

            $byDate[$event] = min($periods, $rounds);
            $last = $date;
        }

        ksort($dates);
        $roundOf = [];
        $round = 1;

        foreach (array_keys($dates) as $event) {
            $round = $byDate[$event] ?? $round;
            $roundOf[$event] = $round;
        }

        $this->roundOf = $roundOf;
        $this->periods = $periods;
    }
}
