<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Competition\CompetitionType;
use App\Repository\TeamRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A team of a club in a competition, named after the club's short name and its number ("Swiss Life 1").
 * League teams have 3 regular players (Stammspieler, WR 12), cup teams 2 players (WR 19). Category and
 * group are assigned by the TK.
 */
#[ORM\Entity(repositoryClass: TeamRepository::class)]
#[ORM\UniqueConstraint(name: 'team_competition_club_number', columns: ['competition_id', 'club_id', 'number'])]
#[Auditable]
final class Team
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Competition $competition;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Club $club;

    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $number;

    #[ORM\ManyToOne]
    public private(set) ?Category $category = null;

    #[ORM\ManyToOne]
    public private(set) ?MatchGroup $group = null;

    /** Contact person of the team (any person, SPEC §3). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?Person $captain = null;

    /** Home venue (league). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?Venue $venue = null;

    /** Position in the cup seeding list. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $seed = null;

    /** Cup: sum of the two players' classifications when the TK seeded the teams (SPEC §2.4). */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $seedPoints = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $withdrawnAt = null;

    /** @var Collection<int, TeamPlayer> */
    #[ORM\OneToMany(targetEntity: TeamPlayer::class, mappedBy: 'team', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['sort' => SortDirection::Ascending])]
    public private(set) Collection $teamPlayers;

    /**
     * @internal use {@see \App\Domain\Team\TeamCreator}, which checks the number
     */
    public function __construct(Competition $competition, Club $club, int $number)
    {
        if (!$competition->type->hasTeams()) {
            throw new \InvalidArgumentException('A tournament has player entries, not teams.');
        }

        $this->id = Uuid::v7();
        $this->competition = $competition;
        $this->club = $club;
        $this->teamPlayers = new ArrayCollection();
        $this->renumber($number);
    }

    /**
     * @internal use {@see \App\Domain\Team\TeamCreator::renumber()}, which keeps numbers unique
     */
    public function renumber(int $number): void
    {
        if ($number < 1) {
            throw new \InvalidArgumentException('The team number must be positive.');
        }

        $this->number = $number;
    }

    /** "Swiss Life 1"; with the competition's team prefix "RUAG Thun S1" */
    public string $name {
        get => $this->club->shortName . ' ' . ($this->competition->teamPrefix ?? '') . $this->number;
    }

    public function changeContact(?Person $captain, ?Venue $venue): void
    {
        if (null !== $venue && !$venue->club->id->equals($this->club->id)) {
            throw new \InvalidArgumentException('The venue must belong to the team\'s club.');
        }

        $this->captain = $captain;
        $this->venue = $venue;
    }

    /**
     * TK: assigns the strength category and (league) the group of the team.
     */
    public function assignTo(?Category $category, ?MatchGroup $group): void
    {
        if (null !== $category && !$category->competition->id->equals($this->competition->id)) {
            throw new \InvalidArgumentException('The category must belong to the team\'s competition.');
        }

        if (null !== $group && (null === $category || !$group->category->id->equals($category->id))) {
            throw new \InvalidArgumentException('The group must belong to the team\'s category.');
        }

        if (null !== $group && CompetitionType::League !== $this->competition->type) {
            throw new \InvalidArgumentException('Only league teams are assigned to groups.');
        }

        $this->category = $category;
        $this->group = $group;
    }

    public function changeSeed(?int $seed, ?int $seedPoints = null): void
    {
        $this->seed = $seed;

        if (null !== $seedPoints) {
            $this->seedPoints = $seedPoints;
        }
    }

    public function withdraw(?\DateTimeImmutable $on): void
    {
        $this->withdrawnAt = $on;
    }

    /**
     * @return list<Player>
     */
    public function players(): array
    {
        $teamPlayers = $this->teamPlayers->toArray();
        usort($teamPlayers, static fn(TeamPlayer $a, TeamPlayer $b): int => $a->sort <=> $b->sort);

        return array_map(static fn(TeamPlayer $teamPlayer): Player => $teamPlayer->player, $teamPlayers);
    }

    /**
     * Whom to write to about the team: its captain, without one (cup teams) all its players.
     *
     * @return list<Person>
     */
    public function contactPersons(): array
    {
        return null !== $this->captain ? [$this->captain] : $this->playerPersons();
    }

    public function hasPlayer(Person $person): bool
    {
        foreach ($this->playerPersons() as $player) {
            if ($player->id->equals($person->id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Its players and its captain, who need not play.
     */
    public function hasMember(Person $person): bool
    {
        return true === $this->captain?->id->equals($person->id) || $this->hasPlayer($person);
    }

    /**
     * Whether the user arranges match dates for the team: its players, its captain and the admins of its club.
     */
    public function isRepresentedBy(AppUser $user): bool
    {
        return $user->isAdminOf($this->club) || $this->hasMember($user->person);
    }

    /**
     * @return list<Person>
     */
    private function playerPersons(): array
    {
        return array_map(static fn(Player $player): Person => $player->person, $this->players());
    }

    /**
     * Sets the regular players (league: up to 3) or the cup players (up to 2) in the given order.
     *
     * @param list<Player> $players
     */
    public function replacePlayers(array $players): void
    {
        $maximum = count($this->competition->format->positions(\App\Domain\Match\Side::Home));

        if (count($players) > $maximum) {
            throw new \InvalidArgumentException(sprintf('A team has at most %d players.', $maximum));
        }

        $ids = array_map(static fn(Player $player): string => $player->id->toRfc4122(), $players);

        if (count($ids) !== count(array_unique($ids))) {
            throw new \InvalidArgumentException('A player can only be listed once.');
        }

        // Players who stay keep their row (only the order changes): Doctrine inserts new rows before it
        // deletes orphans, so re-adding a player would violate the unique (team, player) constraint.
        $existing = [];

        foreach ($this->teamPlayers as $teamPlayer) {
            $existing[$teamPlayer->player->id->toRfc4122()] = $teamPlayer;

            if (!in_array($teamPlayer->player->id->toRfc4122(), $ids, strict: true)) {
                $this->teamPlayers->removeElement($teamPlayer);
            }
        }

        foreach (array_values($players) as $index => $player) {
            $teamPlayer = $existing[$player->id->toRfc4122()] ?? null;
            $teamPlayer?->reorder($index + 1);

            if (null === $teamPlayer) {
                $this->teamPlayers->add(new TeamPlayer($this, $player, $index + 1));
            }
        }
    }
}
