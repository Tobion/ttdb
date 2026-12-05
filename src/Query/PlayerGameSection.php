<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\MatchGroup;

/**
 * The games of a player in one league group (or cup category), singles and doubles apart.
 */
final class PlayerGameSection
{
    /** @var list<PlayerGameRow> newest first */
    public private(set) array $singles = [];

    /** @var list<PlayerGameRow> newest first */
    public private(set) array $doubles = [];

    public function __construct(
        public readonly Competition $competition,
        public readonly ?Category $category,
        public readonly ?MatchGroup $group,
    ) {}

    public function add(PlayerGameRow $row): void
    {
        if ($row->doubles) {
            $this->doubles[] = $row;

            return;
        }

        $this->singles[] = $row;
    }

    /**
     * @param list<PlayerGameRow> $rows
     *
     * @return array{int, int} won, lost (walkovers not counted)
     */
    public static function record(array $rows): array
    {
        $played = array_filter($rows, static fn(PlayerGameRow $row): bool => !$row->isWalkover());
        $won = count(array_filter($played, static fn(PlayerGameRow $row): bool => $row->won));

        return [$won, count($played) - $won];
    }
}
