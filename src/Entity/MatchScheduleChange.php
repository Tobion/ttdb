<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * History of a match's date changes (postponements, SPEC §2.2): shown as "verschoben vom …".
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Index(name: 'match_schedule_change_match_idx', columns: ['match_id'])]
final class MatchScheduleChange
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) TeamMatch $match,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
        public private(set) ?\DateTimeImmutable $oldScheduledAt,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
        public private(set) ?\DateTimeImmutable $newScheduledAt,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        public private(set) ?AppUser $changedBy,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $changedAt,
    ) {
        $this->id = Uuid::v7();
    }
}
