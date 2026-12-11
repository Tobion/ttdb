<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A player's Elo rating after a day (SPEC §2.5): the singles of the day, the rating before (after a
 * reset, if any) and after, rounded. Derived data: written only by
 * {@see \App\Domain\Rating\RatingRecalculator}, which replays the open seasons.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'rating_day_player_day', columns: ['player_id', 'day'])]
#[ORM\Index(name: 'rating_day_season_idx', columns: ['season_id'])]
final class RatingDay
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Player $player,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Season $season,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public private(set) \DateTimeImmutable $day,
        #[ORM\Column(type: Types::SMALLINT)]
        public private(set) int $games,
        #[ORM\Column(type: Types::SMALLINT)]
        public private(set) int $wins,
        #[ORM\Column]
        public private(set) int $ratingBefore,
        #[ORM\Column]
        public private(set) int $rating,
        /** The rating was reset to a classification's starting Elo at the start of the day. */
        #[ORM\Column]
        public private(set) bool $reset,
    ) {
        $this->id = Uuid::v7();
    }
}
