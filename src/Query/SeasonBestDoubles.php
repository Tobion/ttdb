<?php

declare(strict_types=1);

namespace App\Query;

/**
 * The best doubles pair of a season on the season overview (see {@see SeasonOverviewQuery}).
 */
final readonly class SeasonBestDoubles
{
    /**
     * @param array<string, string> $players the two names by player id
     */
    public function __construct(
        public array $players,
        public int $won,
        public int $lost,
    ) {}
}
