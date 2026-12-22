<?php

declare(strict_types=1);

namespace App\Domain\Player;

use App\Entity\Player;

/**
 * A person registered as several players (same first name, last name and e-mail), e.g. with a new licence number
 * in a later season. The player with the highest licence number is kept; the others are merged into it.
 */
final readonly class PlayerDuplicate
{
    /**
     * @param non-empty-list<Player> $removed merged into the kept player and deleted
     * @param array<string, ?string> $seasons player id => the seasons the player is registered in ("2008/09–2015/16")
     * @param ?string $problem why the case is left alone (null: it can be merged)
     */
    public function __construct(
        public Player $kept,
        public array $removed,
        public array $seasons,
        public ?string $problem,
    ) {}
}
