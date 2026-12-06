<?php

declare(strict_types=1);

namespace App\Query;

final readonly class ClubSearchHit
{
    /**
     * @param list<array{name: string, slug: string, season: string}> $teams league teams of the current season
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $slug,
        public ?string $logoUrl,
        public array $teams,
    ) {}
}
