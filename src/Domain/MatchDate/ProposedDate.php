<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

use App\Entity\Venue;

/**
 * One of the dates a team proposes for a match.
 */
final readonly class ProposedDate
{
    public function __construct(
        public \DateTimeImmutable $startsAt,
        public ?Venue $venue,
    ) {}
}
