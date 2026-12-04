<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A period without league matches (holidays, school holidays, cup final evening, …).
 */
#[ORM\Entity]
#[Auditable]
final class BlockedDate
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'blockedDates')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Season $season;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) \DateTimeImmutable $dateFrom;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) \DateTimeImmutable $dateTo;

    #[ORM\Column(length: 100)]
    public private(set) string $reason;

    /**
     * @internal use {@see Season::addBlockedDate()}
     */
    public function __construct(
        Season $season,
        \DateTimeImmutable $dateFrom,
        \DateTimeImmutable $dateTo,
        string $reason,
    ) {
        $this->id = Uuid::v7();
        $this->season = $season;
        $this->change($dateFrom, $dateTo, $reason);
    }

    public function change(\DateTimeImmutable $dateFrom, \DateTimeImmutable $dateTo, string $reason): void
    {
        if ($dateTo < $dateFrom) {
            throw new \InvalidArgumentException('A blocked period cannot end before it starts.');
        }

        $reason = trim($reason);

        if ('' === $reason) {
            throw new \InvalidArgumentException('A blocked period needs a reason.');
        }

        $this->dateFrom = $dateFrom;
        $this->dateTo = $dateTo;
        $this->reason = $reason;
    }

    public function contains(\DateTimeImmutable $date): bool
    {
        $day = $date->format('Y-m-d');

        return $day >= $this->dateFrom->format('Y-m-d') && $day <= $this->dateTo->format('Y-m-d');
    }
}
