<?php

declare(strict_types=1);

namespace App\Domain\Player;

use App\Entity\Classification;
use App\Entity\Player;
use App\Entity\Season;
use App\Repository\ClassificationRepository;
use Psr\Clock\ClockInterface;

/**
 * Determines which classification applies (SPEC §2.5): the newest decision that is already valid.
 * Within a season the reference day is today; for a season that has not started yet its first day,
 * for a past season its last day (the final classification).
 */
final readonly class CurrentClassification
{
    public function __construct(
        private ClassificationRepository $classifications,
        private ClockInterface $clock,
    ) {}

    public function of(Player $player, Season $season): ?Classification
    {
        return $this->classifications->findEffective($player, $season, $season->clampDate($this->clock->now()));
    }
}
