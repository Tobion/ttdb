<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Repository\TournamentRoundRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A round of a tournament, played in one week (SPEC §2.3). Whether it is the final follows from the
 * tournament's ranking rule (SFFS Ranglistenturnier: the last round).
 */
#[ORM\Entity(repositoryClass: TournamentRoundRepository::class)]
#[ORM\UniqueConstraint(name: 'tournament_round_number', columns: ['competition_id', 'number'])]
#[Auditable]
final class TournamentRound
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Competition $competition;

    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $number;

    #[ORM\Column(length: 50)]
    public private(set) string $name;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) \DateTimeImmutable $weekFrom;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) \DateTimeImmutable $weekTo;

    public function __construct(
        Competition $competition,
        int $number,
        string $name,
        \DateTimeImmutable $weekFrom,
        \DateTimeImmutable $weekTo,
    ) {
        if ($number < 1) {
            throw new \InvalidArgumentException('Rounds start at 1.');
        }

        $this->id = Uuid::v7();
        $this->competition = $competition;
        $this->number = $number;
        $this->change($name, $weekFrom, $weekTo);
    }

    public function change(string $name, \DateTimeImmutable $weekFrom, \DateTimeImmutable $weekTo): void
    {
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException('A round needs a name.');
        }

        if ($weekTo < $weekFrom) {
            throw new \InvalidArgumentException('A round ends before it starts.');
        }

        $this->name = $name;
        $this->weekFrom = $weekFrom;
        $this->weekTo = $weekTo;
    }
}
