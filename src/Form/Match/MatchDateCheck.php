<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\Season;
use Psr\Clock\ClockInterface;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A date the teams arrange is in the future and within the season (SPEC §2.4).
 */
final readonly class MatchDateCheck
{
    public function __construct(
        private ClockInterface $clock,
    ) {}

    /**
     * Adds the violation to the context's current path or the given one below it.
     */
    public function validate(
        \DateTimeImmutable $date,
        Season $season,
        ExecutionContextInterface $context,
        string $path = '',
    ): void {
        if ($date <= $this->clock->now()) {
            $context->buildViolation('match.date_in_past')->atPath($path)->addViolation();

            return;
        }

        if ($date->format('Y-m-d') > $season->endsOn->format('Y-m-d')) {
            $context
                ->buildViolation('match.date_after_season', ['%date%' => $season->endsOn->format('d.m.Y')])
                ->atPath($path)
                ->addViolation();
        }
    }
}
