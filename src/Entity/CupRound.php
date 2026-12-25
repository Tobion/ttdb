<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Until when a round of a cup bracket has to be played (SPEC §2.4). Only rounds with a deadline have a record; change
 * it with {@see Category::changeRoundDeadline()}.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'cup_round_number', columns: ['category_id', 'number'])]
#[Auditable]
final class CupRound
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'cupRounds')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) Category $category;

    /** 1 = first round, as in {@see TeamMatch::$cupRound}. */
    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $number;

    /** The last day. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) \DateTimeImmutable $playBy;

    public function __construct(Category $category, int $number, \DateTimeImmutable $playBy)
    {
        if ($number < 1) {
            throw new \InvalidArgumentException('Rounds start at 1.');
        }

        $this->id = Uuid::v7();
        $this->category = $category;
        $this->number = $number;
        $this->changePlayBy($playBy);
    }

    public function changePlayBy(\DateTimeImmutable $playBy): void
    {
        // The same day is no change (nor an entry in the audit log).
        if (($this->playBy ?? null)?->format('Y-m-d') !== $playBy->format('Y-m-d')) {
            $this->playBy = $playBy;
        }
    }
}
