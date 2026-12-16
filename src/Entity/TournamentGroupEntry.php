<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Tournament\EntryStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A player of a tournament group with the position (order of the game list) and the status of the round.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'tournament_group_entry_entry', columns: ['group_id', 'entry_id'])]
#[Auditable]
final class TournamentGroupEntry
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\Column(length: 20, enumType: EntryStatus::class)]
    public private(set) EntryStatus $status = EntryStatus::Played;

    /**
     * @internal use {@see TournamentGroup::add()}
     */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'entries')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) TournamentGroup $group,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) TournamentEntry $entry,
        #[ORM\Column(type: Types::SMALLINT)]
        public private(set) int $position,
    ) {
        $this->id = Uuid::v7();
    }

    /**
     * @internal use {@see TournamentGroup::remove()} or {@see TournamentGroup::sortPlayers()}
     */
    public function moveTo(int $position): void
    {
        $this->position = $position;
    }

    /**
     * @internal use {@see TournamentGroup::changeStatus()}
     */
    public function changeStatus(EntryStatus $status): void
    {
        $this->status = $status;
    }
}
