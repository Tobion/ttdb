<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Repository\ClassificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A player's classification (Klassierung) in a season; higher = stronger. Every change creates a new
 * row so the history is kept; on a given day the newest decision (latest setAt) that is already valid applies, see
 * {@see \App\Domain\Player\CurrentClassification}.
 * New players are classified provisionally by their club until the TK confirms (WR 28.2).
 */
#[ORM\Entity(repositoryClass: ClassificationRepository::class)]
#[ORM\Index(name: 'classification_player_season_idx', columns: ['player_id', 'season_id'])]
#[Auditable]
final class Classification
{
    public const int MIN_VALUE = 1;
    /** The STT classes D1 (1) to A22 (22), SPEC §2.5. */
    public const int MAX_VALUE = 22;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Player $player;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Season $season;

    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $value;

    #[ORM\Column]
    public private(set) bool $provisional;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) \DateTimeImmutable $validFrom;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public private(set) \DateTimeImmutable $setAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?AppUser $setBy;

    /**
     * Resets the player's Elo rating to the starting Elo of this classification from its "valid from" day
     * on (ticked by the TK, SPEC §2.5).
     */
    #[ORM\Column(options: ['default' => false])]
    public private(set) bool $resetsRating = false;

    public function __construct(
        Player $player,
        Season $season,
        int $value,
        bool $provisional,
        \DateTimeImmutable $validFrom,
        \DateTimeImmutable $setAt,
        ?AppUser $setBy = null,
        bool $resetsRating = false,
    ) {
        if ($value < self::MIN_VALUE || $value > self::MAX_VALUE) {
            throw new \InvalidArgumentException(sprintf(
                'A classification must be between %d and %d, got %d.',
                self::MIN_VALUE,
                self::MAX_VALUE,
                $value,
            ));
        }

        $this->id = Uuid::v7();
        $this->player = $player;
        $this->season = $season;
        $this->value = $value;
        $this->provisional = $provisional;
        $this->validFrom = $validFrom;
        $this->setAt = $setAt;
        $this->setBy = $setBy;
        $this->resetsRating = $resetsRating;
    }
}
