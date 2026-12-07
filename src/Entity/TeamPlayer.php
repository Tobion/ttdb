<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A registered player of a team: regular player (league) or cup team player, with its order.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'team_player_team_player', columns: ['team_id', 'player_id'])]
#[Auditable]
final class TeamPlayer
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /**
     * @internal use {@see Team::replacePlayers()}
     */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'teamPlayers')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Team $team,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) Player $player,
        #[ORM\Column(type: Types::SMALLINT)]
        public private(set) int $sort,
    ) {
        $this->id = Uuid::v7();
    }

    /**
     * @internal use {@see Team::replacePlayers()}
     */
    public function reorder(int $sort): void
    {
        $this->sort = $sort;
    }
}
