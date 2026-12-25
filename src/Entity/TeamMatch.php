<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Competition\CompetitionType;
use App\Domain\Match\Forfeit;
use App\Domain\Match\GameDefinition;
use App\Domain\Match\GameResult;
use App\Domain\Match\MatchStatus;
use App\Domain\Match\Side;
use App\Domain\MatchDate\ProposedDate;
use App\Repository\TeamMatchRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A match between two teams (Begegnung) of the league (in a group) or the cup (in a bracket round).
 * The storage is format-agnostic: the games reference their players (SPEC §2.2). Named TeamMatch
 * because "match" is a reserved word in PHP.
 */
#[ORM\Entity(repositoryClass: TeamMatchRepository::class)]
#[ORM\UniqueConstraint(
    name: 'team_match_bracket_slot',
    columns: ['category_id', 'cup_round', 'bracket_slot'],
    options: ['where' => '(category_id IS NOT NULL)'],
)]
#[ORM\Index(name: 'team_match_scheduled_idx', columns: ['scheduled_at'])]
#[Auditable(ignoredFields: ['reminderSentAt', 'pairingAnnouncedAt'])]
final class TeamMatch
{
    /** How long the user who entered the report may still change it (SPEC §2.2.3). */
    public const string AMEND_PERIOD = '+30 minutes';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Competition $competition;

    #[ORM\ManyToOne]
    public private(set) ?MatchGroup $group = null;

    /** League: round of the generated schedule (1…, the second half continuing the count). */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $scheduleRound = null;

    /** Cup: round (1 = first round) and position in the bracket. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $cupRound = null;

    /** Cup: the category (bracket) the match belongs to – also when its teams are not known yet. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public private(set) ?Category $category = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $bracketSlot = null;

    /** Null in the cup until the team is known (or for a bye). */
    #[ORM\ManyToOne]
    public private(set) ?Team $homeTeam;

    #[ORM\ManyToOne]
    public private(set) ?Team $awayTeam;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $scheduledAt;

    /**
     * Cup: the teams agreed on the date themselves (SPEC §2.4) and may change it; a date set by the TK is fixed for them.
     */
    #[ORM\Column]
    public private(set) bool $dateAgreed = false;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?Venue $venue;

    #[ORM\Column(length: 20, enumType: MatchStatus::class)]
    public private(set) MatchStatus $status = MatchStatus::Scheduled;

    #[ORM\Column(length: 10, nullable: true, enumType: Forfeit::class)]
    public private(set) ?Forfeit $forfeit = null;

    /** Games won (denormalised for lists and standings). */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $homeGames = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $awayGames = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public private(set) ?string $remarks = null;

    /** Note shown with the result, e.g. "Forfait" or "unter Protest". */
    #[ORM\Column(length: 255, nullable: true)]
    public private(set) ?string $publicNote = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?AppUser $enteredBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $enteredAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?AppUser $adminChangedBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $adminChangedAt = null;

    /** When the result reminder for the scheduled date was sent (SPEC §2.2); null again on a new date. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $reminderSentAt = null;

    /** Cup: when the two teams were told by e-mail that they play each other; null again for another pairing. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $pairingAnnouncedAt = null;

    /** @var Collection<int, MatchLineup> */
    #[ORM\OneToMany(targetEntity: MatchLineup::class, mappedBy: 'match', cascade: ['persist'], orphanRemoval: true)]
    public private(set) Collection $lineup;

    /** @var Collection<int, Game> */
    #[ORM\OneToMany(targetEntity: Game::class, mappedBy: 'match', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['number' => SortDirection::Ascending])]
    public private(set) Collection $games;

    /** @var Collection<int, MatchDateProposal> cup: the dates the teams proposed to each other, oldest first */
    #[ORM\OneToMany(targetEntity: MatchDateProposal::class, mappedBy: 'match', cascade: ['persist'])]
    #[ORM\OrderBy(['proposedAt' => SortDirection::Ascending])]
    public private(set) Collection $dateProposals;

    public function __construct(
        Competition $competition,
        ?Team $homeTeam,
        ?Team $awayTeam,
        ?\DateTimeImmutable $scheduledAt = null,
        ?Venue $venue = null,
    ) {
        if (null !== $homeTeam && null !== $awayTeam && $homeTeam->id->equals($awayTeam->id)) {
            throw new \InvalidArgumentException('A team cannot play against itself.');
        }

        $this->id = Uuid::v7();
        $this->competition = $competition;
        $this->homeTeam = $homeTeam;
        $this->awayTeam = $awayTeam;
        $this->scheduledAt = $scheduledAt;
        $this->venue = $venue;
        $this->lineup = new ArrayCollection();
        $this->games = new ArrayCollection();
        $this->dateProposals = new ArrayCollection();
    }

    public function placeInGroup(MatchGroup $group): void
    {
        $this->group = $group;
    }

    /**
     * League: the round of the generated schedule.
     */
    public function placeInRound(int $round): void
    {
        if ($round < 1) {
            throw new \InvalidArgumentException('Rounds start at 1.');
        }

        $this->scheduleRound = $round;
    }

    /**
     * Home team becomes away team and vice versa (draft schedule, cup draft); the venue is the new home
     * team's. Not after a result.
     */
    public function swapHomeAndAway(?Venue $venue, ?\DateTimeImmutable $scheduledAt): void
    {
        if ($this->hasResult()) {
            throw new \LogicException('The teams of a match with a result cannot be changed.');
        }

        [$this->homeTeam, $this->awayTeam] = [$this->awayTeam, $this->homeTeam];
        $this->venue = $venue;
        $this->scheduledAt = $scheduledAt;
    }

    public function placeInBracket(Category $category, int $cupRound, int $bracketSlot): void
    {
        $this->category = $category;
        $this->cupRound = $cupRound;
        $this->bracketSlot = $bracketSlot;
    }

    /**
     * Cup: the teams of a bracket match (filled as winners advance). Not after a result. A date agreed by the
     * previous teams is dropped, one set by the TK stays.
     */
    public function pairCupTeams(?Team $homeTeam, ?Team $awayTeam): void
    {
        if ($this->hasResult()) {
            throw new \LogicException('The teams of a match with a result cannot be changed.');
        }

        if (null !== $homeTeam && null !== $awayTeam && $homeTeam->id->equals($awayTeam->id)) {
            throw new \InvalidArgumentException('A team cannot play against itself.');
        }

        $this->homeTeam = $homeTeam;
        $this->awayTeam = $awayTeam;
        $this->pairingAnnouncedAt = null;

        $this->endDateProposal();

        if ($this->dateAgreed) {
            $this->reschedule(null, null);
        }
    }

    public function markPairingAnnounced(\DateTimeImmutable $at): void
    {
        $this->pairingAnnouncedAt = $at;
    }

    /**
     * Cup: the last day to play the match's round, null without a deadline (SPEC §2.4).
     */
    public function playBy(): ?\DateTimeImmutable
    {
        return null === $this->cupRound ? null : $this->category?->roundDeadline($this->cupRound);
    }

    public function isAfterDeadline(\DateTimeImmutable $date): bool
    {
        $playBy = $this->playBy();

        return null !== $playBy && $date->format('Y-m-d') > $playBy->format('Y-m-d');
    }

    /**
     * Public once the cup bracket or the group's schedule is published (drafts: TK only).
     */
    public function isPublic(): bool
    {
        return (
            (null === $this->category || $this->category->isBracketPublished())
            && (null === $this->group || $this->group->isSchedulePublished())
        );
    }

    /**
     * Sets the player of a singles lineup position (A, B, C / X, Y, Z); null = unknown player.
     */
    public function lineUp(Side $side, string $position, ?Player $player): void
    {
        if (!in_array($position, $this->competition->format->positions($side), strict: true)) {
            throw new \InvalidArgumentException(sprintf(
                'Position %s does not exist for the %s team.',
                $position,
                $side->value,
            ));
        }

        foreach ($this->lineup as $entry) {
            if (!($entry->side === $side && $entry->position === $position)) {
                continue;
            }

            $entry->replacePlayer($player);

            return;
        }

        $this->lineup->add(new MatchLineup($this, $side, $position, $player));
    }

    /**
     * Nobody played at the position (the team appeared with fewer players): no lineup row, unlike an
     * unknown player (row without player).
     */
    public function leavePositionEmpty(Side $side, string $position): void
    {
        foreach ($this->lineup as $entry) {
            if (!($entry->side === $side && $entry->position === $position)) {
                continue;
            }

            $this->lineup->removeElement($entry);
        }
    }

    public function isPositionEmpty(Side $side, string $position): bool
    {
        foreach ($this->lineup as $entry) {
            if ($entry->side === $side && $entry->position === $position) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return Player|null null = unknown player (or nobody, see {@see isPositionEmpty()})
     */
    public function lineupPlayer(Side $side, string $position): ?Player
    {
        foreach ($this->lineup as $entry) {
            if ($entry->side === $side && $entry->position === $position) {
                return $entry->player;
            }
        }

        return null;
    }

    /**
     * Records a game of the format (changing an earlier record of the same game in place).
     *
     * @param list<Player|null> $homePlayers null = unknown player; fewer players than the game needs =
     *                                         nobody played (only if that side lost by walkover or
     *                                         the game was not played)
     * @param list<Player|null> $awayPlayers
     */
    public function recordGame(
        GameDefinition $definition,
        GameResult $result,
        array $homePlayers,
        array $awayPlayers,
    ): Game {
        foreach ($this->games as $game) {
            if ($game->number !== $definition->number) {
                continue;
            }

            $game->change($result, $homePlayers, $awayPlayers);

            return $game;
        }

        $game = new Game($this, $definition, $result, $homePlayers, $awayPlayers);
        $this->games->add($game);

        return $game;
    }

    /**
     * Marks the match as played and stores the games won by each team.
     */
    public function complete(): void
    {
        if ($this->games->isEmpty()) {
            throw new \LogicException('A match without games cannot be completed.');
        }

        $this->homeGames = $this->games->filter(static fn(Game $game): bool => Side::Home === $game->winner())->count();
        $this->awayGames = $this->games->filter(static fn(Game $game): bool => Side::Away === $game->winner())->count();
        $this->status = MatchStatus::Played;
        $this->forfeit = null;
        $this->endDateProposal();
    }

    /**
     * Played or decided by forfeit: the match counts for the standings and is read-only for non-TK users.
     */
    public function hasResult(): bool
    {
        return MatchStatus::Played === $this->status || MatchStatus::Forfeit === $this->status;
    }

    /**
     * Until when the user who entered the report may still change it (SPEC §2.2.3): 30 minutes after the
     * entry – the window doesn't restart with a change – unless the TK has changed the match since.
     */
    public function amendableUntil(): ?\DateTimeImmutable
    {
        if (
            null === $this->enteredAt
            || null === $this->enteredBy
            || null !== $this->adminChangedAt && $this->adminChangedAt >= $this->enteredAt
        ) {
            return null;
        }

        return $this->enteredAt->modify(self::AMEND_PERIOD);
    }

    public function isAmendableBy(AppUser $user, \DateTimeImmutable $now): bool
    {
        $until = $this->amendableUntil();

        return null !== $until && $now < $until && true === $this->enteredBy?->id->equals($user->id);
    }

    public function markEntered(?AppUser $by, \DateTimeImmutable $at): void
    {
        $this->enteredBy = $by;
        $this->enteredAt = $at;
    }

    public function markReminded(\DateTimeImmutable $at): void
    {
        $this->reminderSentAt = $at;
    }

    public function markChangedByAdmin(?AppUser $by, \DateTimeImmutable $at): void
    {
        $this->adminChangedBy = $by;
        $this->adminChangedAt = $at;
    }

    public function changeRemarks(?string $remarks): void
    {
        $remarks = null === $remarks ? null : trim($remarks);
        $this->remarks = '' === $remarks ? null : $remarks;
    }

    public function changePublicNote(?string $publicNote): void
    {
        $publicNote = null === $publicNote ? null : trim($publicNote);
        $this->publicNote = '' === $publicNote ? null : $publicNote;
    }

    /**
     * @internal use {@see \App\Domain\Match\MatchScheduler::reschedule()}, which keeps the history
     */
    public function reschedule(?\DateTimeImmutable $scheduledAt, ?Venue $venue): void
    {
        if ($this->scheduledAt?->getTimestamp() !== $scheduledAt?->getTimestamp()) {
            $this->reminderSentAt = null;
            $this->dateAgreed = false;
            $this->endDateProposal();
        }

        $this->scheduledAt = $scheduledAt;
        $this->venue = $venue;
    }

    /**
     * Cup: whether the TK set the date, so the teams can't arrange another one. The date of a postponed match is no
     * longer valid.
     */
    public function isDateFixed(): bool
    {
        return null !== $this->scheduledAt && !$this->dateAgreed && MatchStatus::Postponed !== $this->status;
    }

    /**
     * Cup: whether the two teams can (still) arrange the date themselves (SPEC §2.4).
     */
    public function isDateArrangeable(): bool
    {
        return (
            CompetitionType::Cup === $this->competition->type
            && null !== $this->homeTeam
            && null !== $this->awayTeam
            && !$this->hasResult()
            && MatchStatus::Cancelled !== $this->status
            && !$this->isDateFixed()
        );
    }

    /**
     * Cup: a team proposes dates to the other one. An open proposal has to be replaced first.
     *
     * @internal use {@see \App\Domain\MatchDate\MatchDateProposals::propose()}
     *
     * @param list<ProposedDate> $dates
     */
    public function proposeDates(
        Team $team,
        array $dates,
        ?string $note,
        AppUser $by,
        \DateTimeImmutable $at,
    ): MatchDateProposal {
        if (!$this->isDateArrangeable() || null !== $this->openDateProposal()) {
            throw new \LogicException('No dates can be proposed for this match now.');
        }

        if (!in_array($team, [$this->homeTeam, $this->awayTeam], strict: true)) {
            throw new \InvalidArgumentException('Only the two teams of the match propose dates.');
        }

        $proposal = new MatchDateProposal($this, $team, $dates, $note, $by, $at);
        $this->dateProposals->add($proposal);

        return $proposal;
    }

    public function openDateProposal(): ?MatchDateProposal
    {
        return array_find(
            $this->dateProposals->toArray(),
            static fn(MatchDateProposal $proposal): bool => $proposal->isOpen(),
        );
    }

    /**
     * Only for cup matches: saves loading the proposals of league matches, which have none.
     */
    private function endDateProposal(): void
    {
        if (CompetitionType::Cup === $this->competition->type) {
            $this->openDateProposal()?->end();
        }
    }

    /**
     * Cup: the date and venue the two teams agreed on (SPEC §2.4); a postponed match is open again.
     *
     * @internal use {@see \App\Domain\Match\MatchScheduler::agreeDate()}, which keeps the history
     */
    public function agreeDate(\DateTimeImmutable $scheduledAt, ?Venue $venue): void
    {
        if (!$this->isDateArrangeable()) {
            throw new \LogicException('The teams cannot arrange the date of this match (any more).');
        }

        $this->reschedule($scheduledAt, $venue);
        $this->endDateProposal();
        $this->dateAgreed = true;
        $this->status = MatchStatus::Scheduled;
    }

    /**
     * Lost by forfeit (WR 31/33): all games for the opponent (league 0:10, cup 0:5); both at fault: 0:0.
     */
    public function forfeit(Forfeit $forfeit): void
    {
        $all = $this->competition->format->maxGamesWon();
        [$this->homeGames, $this->awayGames] = match ($forfeit) {
            Forfeit::Home => [0, $all],
            Forfeit::Away => [$all, 0],
            Forfeit::Both => [0, 0],
        };
        $this->status = MatchStatus::Forfeit;
        $this->forfeit = $forfeit;
        $this->endDateProposal();
    }

    public function postpone(): void
    {
        $this->removeResult();
        $this->status = MatchStatus::Postponed;
    }

    public function cancel(): void
    {
        $this->removeResult();
        $this->status = MatchStatus::Cancelled;
        $this->endDateProposal();
    }

    /**
     * Back to an open match without lineup and games (e.g. a report entered for the wrong match).
     */
    public function removeResult(): void
    {
        $this->lineup->clear();
        $this->games->clear();
        $this->homeGames = null;
        $this->awayGames = null;
        $this->forfeit = null;
        $this->status = MatchStatus::Scheduled;
    }

    /**
     * Restores the result from the recorded games, e.g. after a forfeit was set by mistake.
     */
    public function restoreFromGames(): void
    {
        $this->complete();
    }
}
