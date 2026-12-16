<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Scoresheet\ScoresheetPhoto;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A photo of the filled-in sheet the results of a tournament group were entered from (SPEC §2.3), like
 * {@see MatchScoresheet}. A group may have several: its games can be entered in several steps.
 */
#[ORM\Entity]
#[ORM\Index(name: 'tournament_group_scoresheet_group_idx', columns: ['tournament_group_id'])]
final class TournamentGroupScoresheet implements ScoresheetPhoto
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) TournamentGroup $tournamentGroup,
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
