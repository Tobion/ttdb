<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Match\GameDefinition;
use App\Domain\Match\GameResult;
use App\Domain\Match\GameType;
use App\Domain\Tournament\EntryStatus;
use App\Repository\TournamentGroupRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A group of players of a tournament round and category (SPEC §2.3): round robin on one evening at a host
 * club's venue, run by its group leader. A draft until the TK publishes the round.
 */
#[ORM\Entity(repositoryClass: TournamentGroupRepository::class)]
#[Auditable(ignoredFields: ['reminderSentAt'])]
final class TournamentGroup
{
    /** Live entry of the results: until this long after the group's date (SPEC §2.3). */
    public const string LIVE_PERIOD = '+12 hours';

    /** How long the user who completed the results may still change them (SPEC §2.3). */
    public const string AMEND_PERIOD = '+30 minutes';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) TournamentRound $round;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Category $category;

    #[ORM\Column(length: 50)]
    public private(set) string $name;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $scheduledAt = null;

    #[ORM\ManyToOne]
    public private(set) ?Venue $venue = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?TournamentEntry $leader = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $publishedAt = null;

    /** When the result reminder for the scheduled date was sent (SPEC §2.2); null again on a new date. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $reminderSentAt = null;

    /** Who completed the results (the save that entered the last missing game) and when. */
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

    /** @var Collection<int, TournamentGroupEntry> */
    #[ORM\OneToMany(
        targetEntity: TournamentGroupEntry::class,
        mappedBy: 'group',
        cascade: ['persist'],
        orphanRemoval: true,
    )]
    #[ORM\OrderBy(['position' => SortDirection::Ascending])]
    public private(set) Collection $entries;

    /** @var Collection<int, Game> */
    #[ORM\OneToMany(targetEntity: Game::class, mappedBy: 'tournamentGroup', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['number' => SortDirection::Ascending])]
    public private(set) Collection $games;

    public function __construct(TournamentRound $round, Category $category, string $name)
    {
        if (!$category->competition->id->equals($round->competition->id)) {
            throw new \InvalidArgumentException('The category belongs to another competition.');
        }

        $this->id = Uuid::v7();
        $this->round = $round;
        $this->category = $category;
        $this->entries = new ArrayCollection();
        $this->games = new ArrayCollection();
        $this->rename($name);
    }

    public function rename(string $name): void
    {
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException('A group needs a name.');
        }

        $this->name = $name;
    }

    public function schedule(?\DateTimeImmutable $at, ?Venue $venue, ?TournamentEntry $leader): void
    {
        if (null !== $leader && null === $this->membership($leader)) {
            throw new \InvalidArgumentException('The group leader must play in the group.');
        }

        if (null === $at && $this->isPublished()) {
            throw new \InvalidArgumentException('A published group needs a date.');
        }

        if ($this->scheduledAt?->getTimestamp() !== $at?->getTimestamp()) {
            $this->reminderSentAt = null;
        }

        $this->scheduledAt = $at;
        $this->venue = $venue;
        $this->leader = $leader;
    }

    /**
     * Adds a player at the end (the order of the games goes by the positions). Only in a draft.
     */
    public function add(TournamentEntry $entry): void
    {
        $this->assertDraft();

        if (null !== $this->membership($entry)) {
            return;
        }

        if (null === $entry->category || !$entry->category->id->equals($this->category->id)) {
            throw new \InvalidArgumentException('The player plays in another category.');
        }

        $this->entries->add(new TournamentGroupEntry($this, $entry, $this->entries->count() + 1));
    }

    /**
     * Removes a player (moved to another group). Only in a draft.
     */
    public function remove(TournamentEntry $entry): void
    {
        $this->assertDraft();
        $membership = $this->membership($entry);

        if (null === $membership) {
            return;
        }

        $this->entries->removeElement($membership);

        if ($this->leader === $entry) {
            $this->leader = null;
        }

        foreach ($this->byPosition() as $index => $remaining) {
            $remaining->moveTo($index + 1);
        }
    }

    /**
     * Puts the players in the given order (strongest first). Only in a draft.
     *
     * @param list<TournamentEntry> $entries all players of the group
     */
    public function sortPlayers(array $entries): void
    {
        $this->assertDraft();

        if (count($entries) !== $this->entries->count()) {
            throw new \InvalidArgumentException('Every player of the group needs a position.');
        }

        foreach ($entries as $index => $entry) {
            ($this->membership($entry) ?? throw new \InvalidArgumentException(
                'Not a player of the group.',
            ))->moveTo($index + 1);
        }
    }

    /**
     * @return list<TournamentGroupEntry>
     */
    public function byPosition(): array
    {
        $entries = $this->entries->getValues();
        usort(
            $entries,
            static fn(TournamentGroupEntry $a, TournamentGroupEntry $b): int => $a->position <=> $b->position,
        );

        return $entries;
    }

    public function membership(TournamentEntry $entry): ?TournamentGroupEntry
    {
        foreach ($this->entries as $membership) {
            if ($membership->entry->id->equals($entry->id)) {
                return $membership;
            }
        }

        return null;
    }

    public function changeStatus(TournamentEntry $entry, EntryStatus $status): void
    {
        ($this->membership($entry) ?? throw new \InvalidArgumentException('Not a player of the group.'))->changeStatus(
            $status,
        );
    }

    /**
     * The game between the players at two positions (number = place in the game order). Only when
     * published; a correction updates the game in place.
     */
    public function recordGame(int $number, int $homePosition, int $awayPosition, GameResult $result): Game
    {
        if (!$this->isPublished()) {
            throw new \LogicException('Results can only be entered for published groups.');
        }

        $home = $this->atPosition($homePosition);
        $away = $this->atPosition($awayPosition);
        $definition = new GameDefinition($number, GameType::Single, $homePosition . '–' . $awayPosition, [], []);

        $existing = $this->games->findFirst(static fn(int $key, Game $game): bool => $game->number === $number);

        if (null !== $existing) {
            $existing->change($result, [$home->player], [$away->player]);

            return $existing;
        }

        $game = new Game($this, $definition, $result, [$home->player], [$away->player]);
        $this->games->add($game);

        return $game;
    }

    /**
     * Takes back an entered game (the TK empties it in the result form): not entered again.
     */
    public function removeGame(int $number): void
    {
        if (!$this->isPublished()) {
            throw new \LogicException('Results can only be entered for published groups.');
        }

        $game = $this->games->findFirst(static fn(int $key, Game $game): bool => $game->number === $number);

        if (null !== $game) {
            $this->games->removeElement($game);
        }
    }

    public function atPosition(int $position): TournamentEntry
    {
        foreach ($this->entries as $membership) {
            if ($membership->position === $position) {
                return $membership->entry;
            }
        }

        throw new \InvalidArgumentException(sprintf('No player at position %d.', $position));
    }

    /**
     * Published with its round: the group is public and results can be entered.
     */
    /**
     * Only with a date: the games of a group count on that day (standings, later the Elo rating).
     */
    public function publish(\DateTimeImmutable $at): void
    {
        if (null === $this->scheduledAt) {
            throw new \LogicException('A group needs a date before it is published.');
        }

        $this->publishedAt ??= $at;
    }

    /**
     * Until when results can be entered live, also partly (SPEC §2.3): 12 hours after the date.
     */
    public function liveUntil(): ?\DateTimeImmutable
    {
        return $this->scheduledAt?->modify(self::LIVE_PERIOD);
    }

    /**
     * The save that completed the results (a user's, not the TK's).
     */
    public function markEntered(AppUser $by, \DateTimeImmutable $at): void
    {
        $this->enteredBy = $by;
        $this->enteredAt = $at;
    }

    public function markChangedByAdmin(?AppUser $by, \DateTimeImmutable $at): void
    {
        $this->adminChangedBy = $by;
        $this->adminChangedAt = $at;
    }

    /**
     * Until when the user who completed the results may still change them (SPEC §2.3): 30 minutes after
     * completing – not restarted by a change –, unless the TK has changed them since.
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

    public function markReminded(\DateTimeImmutable $at): void
    {
        $this->reminderSentAt = $at;
    }

    public function isPublished(): bool
    {
        return null !== $this->publishedAt;
    }

    private function assertDraft(): void
    {
        if ($this->isPublished()) {
            throw new \LogicException('The players of a published group are fixed.');
        }
    }
}
