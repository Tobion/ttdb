<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\MatchDate\ProposalImpossible;
use App\Domain\MatchDate\ProposalStatus;
use App\Domain\MatchDate\ProposedDate;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Dates a team proposes to the other one for their match (SPEC §2.4 "Arranging the date"). At most one per match is open.
 */
#[ORM\Entity]
#[ORM\Index(name: 'match_date_proposal_match_idx', columns: ['match_id'])]
#[ORM\UniqueConstraint(
    name: 'match_date_proposal_open',
    columns: ['match_id'],
    options: ['where' => "((status)::text = 'open'::text)"],
)]
final class MatchDateProposal
{
    public const int MAX_NOTE_LENGTH = 500;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\Column(length: 500, nullable: true)]
    public private(set) ?string $note;

    #[ORM\Column(length: 10, enumType: ProposalStatus::class)]
    public private(set) ProposalStatus $status = ProposalStatus::Open;

    /** Who accepted, declined, withdrew or replaced it. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?AppUser $answeredBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $answeredAt = null;

    #[ORM\Column(length: 500, nullable: true)]
    public private(set) ?string $answerNote = null;

    /** @var Collection<int, MatchDateOption> */
    #[ORM\OneToMany(targetEntity: MatchDateOption::class, mappedBy: 'proposal', cascade: ['persist'])]
    #[ORM\OrderBy(['startsAt' => SortDirection::Ascending])]
    public private(set) Collection $options;

    /**
     * @internal use {@see TeamMatch::proposeDates()}
     *
     * @param list<ProposedDate> $dates
     */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'dateProposals')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) TeamMatch $match,
        /** The proposing team; the other one answers. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Team $team,
        array $dates,
        ?string $note,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        public private(set) ?AppUser $proposedBy,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $proposedAt,
    ) {
        if ([] === $dates) {
            throw new \InvalidArgumentException('A proposal needs at least one date.');
        }

        $this->id = Uuid::v7();
        $this->note = self::note($note);
        $this->options = new ArrayCollection();

        foreach ($dates as $date) {
            $this->options->add(new MatchDateOption($this, $date->startsAt, $date->venue));
        }
    }

    public function isOpen(): bool
    {
        return ProposalStatus::Open === $this->status;
    }

    public function answeringTeam(): ?Team
    {
        $home = $this->match->homeTeam;

        return true === $home?->id->equals($this->team->id) ? $this->match->awayTeam : $home;
    }

    /**
     * @throws ProposalImpossible
     */
    public function accept(MatchDateOption $option, AppUser $by, \DateTimeImmutable $at): void
    {
        if (!$option->proposal->id->equals($this->id)) {
            throw new \InvalidArgumentException('The date belongs to another proposal.');
        }

        if ($option->startsAt <= $at) {
            throw ProposalImpossible::datePassed();
        }

        $this->close(ProposalStatus::Accepted, $by, $at);
        $option->accept();
    }

    /**
     * @throws ProposalImpossible
     */
    public function decline(?string $note, AppUser $by, \DateTimeImmutable $at): void
    {
        $this->close(ProposalStatus::Declined, $by, $at);
        $this->answerNote = self::note($note);
    }

    /**
     * @throws ProposalImpossible
     */
    public function withdraw(AppUser $by, \DateTimeImmutable $at): void
    {
        $this->close(ProposalStatus::Withdrawn, $by, $at);
    }

    /**
     * @throws ProposalImpossible
     */
    public function replace(AppUser $by, \DateTimeImmutable $at): void
    {
        $this->close(ProposalStatus::Replaced, $by, $at);
    }

    /**
     * @internal use the methods of {@see TeamMatch}: a date, a result, a cancellation or a new pairing ends it
     */
    public function end(): void
    {
        $this->status = ProposalStatus::Ended;
    }

    private function close(ProposalStatus $status, AppUser $by, \DateTimeImmutable $at): void
    {
        if (!$this->isOpen()) {
            throw ProposalImpossible::closed();
        }

        $this->status = $status;
        $this->answeredBy = $by;
        $this->answeredAt = $at;
    }

    private static function note(?string $note): ?string
    {
        $note = mb_substr(trim($note ?? ''), start: 0, length: self::MAX_NOTE_LENGTH);

        return '' === $note ? null : $note;
    }
}
