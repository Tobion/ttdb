<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Scoresheet\ScoresheetStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * An uploaded photo of the paper match form (SPEC §2.2.4), kept as evidence for the TK; every upload is
 * kept. The file lives in private storage ({@see \App\Domain\Scoresheet\ScoresheetStorage}).
 */
#[ORM\Entity]
#[ORM\Index(name: 'match_scoresheet_match_idx', columns: ['match_id'])]
final class MatchScoresheet
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\Column(length: 20, enumType: ScoresheetStatus::class)]
    public private(set) ScoresheetStatus $status = ScoresheetStatus::Failed;

    /** Model that answered (with the refusal fallback it may differ from the requested one). */
    #[ORM\Column(length: 50, nullable: true)]
    public private(set) ?string $model = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?int $inputTokens = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?int $outputTokens = null;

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

    public function markRecognized(string $model, int $inputTokens, int $outputTokens): void
    {
        $this->status = ScoresheetStatus::Recognized;
        $this->model = $model;
        $this->inputTokens = $inputTokens;
        $this->outputTokens = $outputTokens;
    }
}
