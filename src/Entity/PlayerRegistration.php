<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Player\RegistrationStatus;
use App\Repository\PlayerRegistrationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Registration of a player for a club in a season (Meldeliste, WR 27). A player plays for only one
 * club per season (WR 27.2), enforced by a unique constraint.
 */
#[ORM\Entity(repositoryClass: PlayerRegistrationRepository::class)]
#[ORM\UniqueConstraint(name: 'player_registration_player_season', columns: ['player_id', 'season_id'])]
#[ORM\Index(name: 'player_registration_club_season_idx', columns: ['club_id', 'season_id'])]
#[Auditable]
final class PlayerRegistration
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Player $player;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Season $season;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Club $club;

    #[ORM\Column(length: 20, enumType: RegistrationStatus::class)]
    public private(set) RegistrationStatus $status = RegistrationStatus::Pending;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $registeredAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?AppUser $registeredBy;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $confirmedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?AppUser $confirmedBy = null;

    public function __construct(
        Player $player,
        Season $season,
        Club $club,
        \DateTimeImmutable $registeredAt,
        ?AppUser $registeredBy = null,
    ) {
        $this->id = Uuid::v7();
        $this->player = $player;
        $this->season = $season;
        $this->club = $club;
        $this->registeredAt = $registeredAt;
        $this->registeredBy = $registeredBy;
    }

    public bool $confirmed {
        get => RegistrationStatus::Confirmed === $this->status;
    }

    /**
     * Use {@see \App\Domain\Player\RegistrationConfirmer::confirm()}, which also assigns the licence number.
     *
     * @internal
     */
    public function markConfirmed(\DateTimeImmutable $at, ?AppUser $by): void
    {
        if ($this->confirmed) {
            throw new \LogicException('The registration is already confirmed.');
        }

        if (null === $this->player->licenceNumber) {
            throw new \LogicException('A registration can only be confirmed for a player with a licence number.');
        }

        $this->status = RegistrationStatus::Confirmed;
        $this->confirmedAt = $at;
        $this->confirmedBy = $by;
    }
}
