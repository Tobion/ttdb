<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Tournament\CategoryAssignment;
use App\Repository\TournamentEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A player registered for a tournament (SPEC §2.3) – the tournament's counterpart of a team. Doubles
 * entries would add a partner later.
 */
#[ORM\Entity(repositoryClass: TournamentEntryRepository::class)]
#[ORM\UniqueConstraint(name: 'tournament_entry_player', columns: ['competition_id', 'player_id'])]
#[Auditable]
final class TournamentEntry
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Competition $competition;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Player $player;

    /** Null: not assigned yet. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?Category $category = null;

    #[ORM\Column(length: 10, enumType: CategoryAssignment::class)]
    public private(set) CategoryAssignment $categoryAssignment = CategoryAssignment::Automatic;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $registeredAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?AppUser $registeredBy;

    public function __construct(Competition $competition, Player $player, \DateTimeImmutable $at, ?AppUser $by)
    {
        $this->id = Uuid::v7();
        $this->competition = $competition;
        $this->player = $player;
        $this->registeredAt = $at;
        $this->registeredBy = $by;
    }

    /**
     * @param ?Category $category a category of the entry's tournament (null: unassigned)
     */
    public function assignCategory(?Category $category, CategoryAssignment $assignment): void
    {
        if (null !== $category && !$category->competition->id->equals($this->competition->id)) {
            throw new \InvalidArgumentException('The category belongs to another competition.');
        }

        $this->category = $category;
        $this->categoryAssignment = $assignment;
    }
}
