<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Scoresheet\ScoresheetStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One scoresheet photo recognition (Claude request) – usage and cost log, also for photos that were
 * never saved (SPEC §2.2.4). Holds no photo.
 */
#[ORM\Entity]
#[ORM\Index(name: 'scoresheet_recognition_at_idx', columns: ['recognized_at'])]
final class ScoresheetRecognition
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?TeamMatch $match;

    /** Instead of the match: the photo is of a tournament group's sheet. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?TournamentGroup $tournamentGroup;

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
        TeamMatch|TournamentGroup $sheetOf,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        public private(set) ?AppUser $user,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $recognizedAt,
    ) {
        $this->id = Uuid::v7();
        $this->match = $sheetOf instanceof TeamMatch ? $sheetOf : null;
        $this->tournamentGroup = $sheetOf instanceof TournamentGroup ? $sheetOf : null;
    }

    public function markRecognized(string $model, int $inputTokens, int $outputTokens): void
    {
        $this->status = ScoresheetStatus::Recognized;
        $this->model = $model;
        $this->inputTokens = $inputTokens;
        $this->outputTokens = $outputTokens;
    }
}
