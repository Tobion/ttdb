<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A player's Elo rating frozen at the end of the freeze's day (SPEC §2.5, §2.9): where the replay starts.
 * Written only by {@see \App\Domain\Rating\SeasonRatingClosing}.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'starting_rating_freeze_player', columns: ['freeze_id', 'player_id'])]
final class StartingRating
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) RatingFreeze $freeze,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Player $player,
        #[ORM\Column]
        public private(set) int $rating,
    ) {
        $this->id = Uuid::v7();
    }
}
