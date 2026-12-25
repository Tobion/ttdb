<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One of the dates of a {@see MatchDateProposal}.
 */
#[ORM\Entity]
#[ORM\Index(name: 'match_date_option_proposal_idx', columns: ['proposal_id'])]
#[ORM\UniqueConstraint(name: 'match_date_option_accepted', columns: ['proposal_id'], options: ['where' => 'accepted'])]
final class MatchDateOption
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /** The other team chose this date. */
    #[ORM\Column]
    public private(set) bool $accepted = false;

    /**
     * @internal created by {@see MatchDateProposal}
     */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'options')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) MatchDateProposal $proposal,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $startsAt,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        public private(set) ?Venue $venue,
    ) {
        $this->id = Uuid::v7();
    }

    /**
     * @internal use {@see MatchDateProposal::accept()}
     */
    public function accept(): void
    {
        $this->accepted = true;
    }
}
