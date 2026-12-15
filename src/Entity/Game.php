<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Match\GameDefinition;
use App\Domain\Match\GameResult;
use App\Domain\Match\GameStatus;
use App\Domain\Match\GameType;
use App\Domain\Match\SetScore;
use App\Domain\Match\Side;
use App\Repository\GameRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One game (Einzel or Doppel) of a team match – or of a tournament group (SPEC §2.3) – with its players
 * and, if known, the ball points per set. Exactly one of match and tournament group is set (DB check).
 */
#[ORM\Entity(repositoryClass: GameRepository::class)]
#[ORM\UniqueConstraint(name: 'game_match_number', columns: ['match_id', 'number'])]
#[ORM\UniqueConstraint(name: 'game_tournament_group_number', columns: ['tournament_group_id', 'number'])]
#[Auditable]
final class Game
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'games')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public private(set) ?TeamMatch $match = null;

    #[ORM\ManyToOne(inversedBy: 'games')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public private(set) ?TournamentGroup $tournamentGroup = null;

    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $number;

    #[ORM\Column(length: 10, enumType: GameType::class)]
    public private(set) GameType $type;

    /** "A-X", "Doppel", … */
    #[ORM\Column(length: 10)]
    public private(set) string $label;

    #[ORM\Column(length: 20, enumType: GameStatus::class)]
    public private(set) GameStatus $status;

    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $homeSets;

    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $awaySets;

    /** @var Collection<int, GamePlayer> */
    #[ORM\OneToMany(targetEntity: GamePlayer::class, mappedBy: 'game', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['side' => SortDirection::Descending, 'slot' => SortDirection::Ascending])]
    public private(set) Collection $players;

    /** @var Collection<int, GameSet> */
    #[ORM\OneToMany(targetEntity: GameSet::class, mappedBy: 'game', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['number' => SortDirection::Ascending])]
    public private(set) Collection $sets;

    /**
     * @internal use {@see TeamMatch::recordGame()} or the tournament's result entry
     *
     * @param list<Player|null> $homePlayers
     * @param list<Player|null> $awayPlayers
     */
    public function __construct(
        TeamMatch|TournamentGroup $parent,
        GameDefinition $definition,
        GameResult $result,
        array $homePlayers,
        array $awayPlayers,
    ) {
        $this->id = Uuid::v7();

        $this->match = $parent instanceof TeamMatch ? $parent : null;
        $this->tournamentGroup = $parent instanceof TournamentGroup ? $parent : null;

        $this->number = $definition->number;
        $this->type = $definition->type;
        $this->label = $definition->label;
        $this->players = new ArrayCollection();
        $this->sets = new ArrayCollection();
        $this->change($result, $homePlayers, $awayPlayers);
    }

    /**
     * Changes result and players in place (so a correction updates the rows instead of replacing them).
     *
     * @internal use {@see TeamMatch::recordGame()}
     *
     * @param list<Player|null> $homePlayers
     * @param list<Player|null> $awayPlayers
     */
    public function change(GameResult $result, array $homePlayers, array $awayPlayers): void
    {
        $this->assertPlayerCount($result, Side::Home, $homePlayers);
        $this->assertPlayerCount($result, Side::Away, $awayPlayers);
        $this->status = $result->status;
        $this->homeSets = $result->homeSets;
        $this->awaySets = $result->awaySets;

        foreach ([Side::Home->value => $homePlayers, Side::Away->value => $awayPlayers] as $side => $players) {
            foreach ($players as $index => $player) {
                $this->assignPlayer(Side::from($side), $index + 1, $player);
            }

            $this->removePlayersAfter(Side::from($side), count($players));
        }

        foreach ($this->sets as $set) {
            if ($set->number <= count($result->sets)) {
                continue;
            }

            $this->sets->removeElement($set);
        }

        foreach ($result->sets as $index => $score) {
            $this->assignSet($index + 1, $score);
        }
    }

    public function winner(): ?Side
    {
        return match (true) {
            $this->homeSets > $this->awaySets => Side::Home,
            $this->awaySets > $this->homeSets => Side::Away,
            default => null,
        };
    }

    /**
     * @return list<Player|null> null = unknown player; fewer than {@see GameType::playersPerSide()} =
     *                           nobody played (walkover)
     */
    public function playersOf(Side $side): array
    {
        return array_values(array_map(
            static fn(GamePlayer $gamePlayer): ?Player => $gamePlayer->player,
            array_filter(
                $this->players->toArray(),
                static fn(GamePlayer $gamePlayer): bool => $gamePlayer->side === $side,
            ),
        ));
    }

    /**
     * @return list<SetScore>
     */
    public function setScores(): array
    {
        return array_values(
            $this->sets->map(
                static fn(GameSet $set): SetScore => new SetScore($set->homePoints, $set->awayPoints),
            )->toArray(),
        );
    }

    /**
     * Fewer players than the game needs = nobody played; only for the loser of a walkover or a game not
     * played.
     *
     * @param list<Player|null> $players
     */
    private function assertPlayerCount(GameResult $result, Side $side, array $players): void
    {
        $needed = $this->type->playersPerSide();
        $lostWithoutPlaying =
            GameStatus::NotPlayed === $result->status
            || GameStatus::Walkover === $result->status && $side !== $result->winner();

        if (!(count($players) === $needed || count($players) < $needed && $lostWithoutPlaying)) {
            throw new \InvalidArgumentException(sprintf(
                'Game %d needs %d player(s) per side (fewer only for the loser of a walkover or a game not played).',
                $this->number,
                $needed,
            ));
        }
    }

    private function removePlayersAfter(Side $side, int $slot): void
    {
        foreach ($this->players as $gamePlayer) {
            if (!($gamePlayer->side === $side && $gamePlayer->slot > $slot)) {
                continue;
            }

            $this->players->removeElement($gamePlayer);
        }
    }

    private function assignPlayer(Side $side, int $slot, ?Player $player): void
    {
        foreach ($this->players as $gamePlayer) {
            if (!($gamePlayer->side === $side && $gamePlayer->slot === $slot)) {
                continue;
            }

            $gamePlayer->replacePlayer($player);

            return;
        }

        $this->players->add(new GamePlayer($this, $side, $slot, $player));
    }

    private function assignSet(int $number, SetScore $score): void
    {
        foreach ($this->sets as $set) {
            if ($set->number !== $number) {
                continue;
            }

            $set->changePoints($score->home, $score->away);

            return;
        }

        $this->sets->add(new GameSet($this, $number, $score->home, $score->away));
    }
}
