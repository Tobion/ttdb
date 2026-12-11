<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A player's Elo rating at the start of a season, frozen when the previous season was closed (SPEC §2.5).
 * Written only by {@see \App\Domain\Rating\SeasonRatingClosing}.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'starting_rating_season_player', columns: ['season_id', 'player_id'])]
final class StartingRating
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Season $season,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Player $player,
        #[ORM\Column]
        public private(set) int $rating,
    ) {
        $this->id = Uuid::v7();
    }
}
