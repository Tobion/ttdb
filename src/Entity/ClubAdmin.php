<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Grants a user the club admin role for one club (a club can have several; independent of a person's role in the club, e.g. TK-Chef): manage its players, teams and venues.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'club_admin_user_club', columns: ['user_id', 'club_id'])]
#[Auditable]
final class ClubAdmin
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'clubAdmins')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) AppUser $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Club $club;

    /**
     * @internal use {@see AppUser::makeAdminOf()} to keep both sides of the relation in sync
     */
    public function __construct(AppUser $user, Club $club)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->club = $club;
    }
}
