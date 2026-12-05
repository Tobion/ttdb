<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Match\Side;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The player at a singles position (A, B, C / X, Y, Z) of a match; null = "Unbekannter Spieler".
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'match_lineup_position', columns: ['match_id', 'side', 'position'])]
#[Auditable]
final class MatchLineup
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /**
     * @internal use {@see TeamMatch::lineUp()}
     */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'lineup')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) TeamMatch $match,
        #[ORM\Column(length: 4, enumType: Side::class)]
        public private(set) Side $side,
        #[ORM\Column(length: 1)]
        public private(set) string $position,
        #[ORM\ManyToOne]
        public private(set) ?Player $player,
    ) {
        $this->id = Uuid::v7();
    }

    /**
     * @internal use {@see TeamMatch::lineUp()}
     */
    public function replacePlayer(?Player $player): void
    {
        $this->player = $player;
    }
}
