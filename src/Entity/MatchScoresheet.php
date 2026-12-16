<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Scoresheet\ScoresheetPhoto;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The photo of the paper match form a report was saved with (SPEC §2.2.4), kept as evidence for the
 * TK; the TK can delete it. The file lives in private storage ({@see \App\Domain\Scoresheet\ScoresheetStorage}).
 */
#[ORM\Entity]
#[ORM\Index(name: 'match_scoresheet_match_idx', columns: ['match_id'])]
final class MatchScoresheet implements ScoresheetPhoto
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) TeamMatch $match,
        #[ORM\Column(length: 100)]
        public private(set) string $fileName,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        public private(set) ?AppUser $uploadedBy,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $uploadedAt,
    ) {
        $this->id = Uuid::v7();
    }
}
