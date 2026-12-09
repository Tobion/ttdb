<?php

declare(strict_types=1);

namespace App\Query;

use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A team's placement for its card on the club page (see {@see TeamPlacementQuery}): the short badge ("3.",
 * "1/8") and what it means.
 */
final readonly class TeamPlacement
{
    public function __construct(
        public string $badge,
        public TranslatableInterface $description,
    ) {}
}
