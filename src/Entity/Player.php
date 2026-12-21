<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Repository\PlayerRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A person playing in competitions. The SFFS licence number is stable across seasons and assigned
 * when the TK confirms the first registration (see {@see \App\Domain\Player\RegistrationConfirmer}).
 */
#[ORM\Entity(repositoryClass: PlayerRepository::class)]
#[Auditable]
final class Player
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    public private(set) Person $person;

    #[ORM\Column(nullable: true, unique: true)]
    public private(set) ?int $licenceNumber = null;

    public function __construct(Person $person)
    {
        $this->id = Uuid::v7();
        $this->person = $person;
    }

    /**
     * The player belongs to another record of the same person (merging duplicates); games, registrations and
     * ratings stay with the player.
     */
    public function moveTo(Person $person): void
    {
        $this->person = $person;
    }

    public function assignLicenceNumber(int $licenceNumber): void
    {
        if (null !== $this->licenceNumber) {
            throw new \LogicException(sprintf(
                'Player %s already has licence number %d.',
                $this->person->fullName,
                $this->licenceNumber,
            ));
        }

        if ($licenceNumber < 1) {
            throw new \InvalidArgumentException('A licence number must be positive.');
        }

        $this->licenceNumber = $licenceNumber;
    }

    /**
     * The licence number was issued to another player (legacy data: numbers reused over the years); this
     * player keeps the games, without a number.
     */
    public function releaseLicenceNumber(): void
    {
        $this->licenceNumber = null;
    }
}
