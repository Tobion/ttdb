<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Match\Side;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A player of a game (slot 1, or 1 and 2 in doubles); null = "Unbekannter Spieler" (SPEC §2.2.2).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'game_player_slot', columns: ['game_id', 'side', 'slot'])]
#[ORM\Index(name: 'game_player_player_idx', columns: ['player_id'])]
#[Auditable]
final class GamePlayer
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /**
     * @internal created by {@see Game}
     */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'players')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Game $game,
        #[ORM\Column(length: 4, enumType: Side::class)]
        public private(set) Side $side,
        #[ORM\Column(type: Types::SMALLINT)]
        public private(set) int $slot,
        #[ORM\ManyToOne]
        public private(set) ?Player $player,
    ) {
        $this->id = Uuid::v7();
    }

    /**
     * @internal use {@see TeamMatch::recordGame()}
     */
    public function replacePlayer(?Player $player): void
    {
        $this->player = $player;
    }
}
