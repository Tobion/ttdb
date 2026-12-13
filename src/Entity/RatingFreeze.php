<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The Elo ratings frozen up to a day (SPEC §2.5, §2.9): every rated player's rating at the end of that day is kept
 * as a {@see StartingRating}; the replay starts from the latest freeze and never replays the days up to it (in all
 * regions). Written only by {@see \App\Domain\Rating\SeasonRatingClosing}; freezes only move forward.
 */
#[ORM\Entity]
final class RatingFreeze
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    public function __construct(
        /** The last day whose games are frozen (the end of the closed season). */
        #[ORM\Column(type: Types::DATE_IMMUTABLE, unique: true)]
        public private(set) \DateTimeImmutable $frozenOn,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $frozenAt,
    ) {
        $this->id = Uuid::v7();
    }
}
