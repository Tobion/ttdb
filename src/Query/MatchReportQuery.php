<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\GameStatus;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use App\Domain\Player\CurrentClassification;
use App\Entity\Classification;
use App\Entity\Game;
use App\Entity\MatchScheduleChange;
use App\Entity\Player;
use App\Entity\TeamMatch;
use App\Repository\ClassificationRepository;
use App\Repository\TeamMatchRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Read model of the match report page (SPEC §2.2.1).
 */
final readonly class MatchReportQuery
{
    public function __construct(
        private ClassificationRepository $classifications,
        private TeamMatchRepository $matches,
        private EntityManagerInterface $entityManager,
    ) {}

    public function forMatch(TeamMatch $match): MatchReportView
    {
        $this->matches->loadDetails($match);
        $classifications = $this->classificationsOf($match);

        return new MatchReportView(
            match: $match,
            lineups: [
                Side::Home->value => $this->lineup($match, Side::Home, $classifications),
                Side::Away->value => $this->lineup($match, Side::Away, $classifications),
            ],
            doubles: $this->doubles($match, $classifications),
            games: array_values(array_map(static fn(Game $game): array => self::gameRow(
                $game,
                $classifications,
            ), $match->games->toArray())),
            totals: self::totals($match),
            scheduleChanges: $this->entityManager->getRepository(MatchScheduleChange::class)->findBy([
                'match' => $match,
            ], ['changedAt' => 'ASC']),
        );
    }

    /**
     * The classification of each player of the match on the match day (one query for all).
     *
     * @return array<string, int> by player id
     */
    private function classificationsOf(TeamMatch $match): array
    {
        $players = [];

        foreach ($match->games as $game) {
            foreach ($game->players as $gamePlayer) {
                if (null === $gamePlayer->player) {
                    continue;
                }

                $players[$gamePlayer->player->id->toRfc4122()] = $gamePlayer->player;
            }
        }

        $day = $match->competition->season->clampDate($match->scheduledAt ?? new \DateTimeImmutable());

        return array_map(
            static fn(Classification $classification): int => $classification->value,
            CurrentClassification::effectiveByPlayer(
                $this->classifications->findForPlayers(array_values($players), $day),
                $day,
            ),
        );
    }

    /**
     * @param array<string, int> $classifications by player id
     *
     * @return list<array{position: string, player: ?Player, classification: ?int, absent: bool}>
     */
    private function lineup(TeamMatch $match, Side $side, array $classifications): array
    {
        if ($match->games->isEmpty()) {
            return [];
        }

        return array_map(
            static fn(string $position): array => (
                (
                    $match->isPositionEmpty($side, $position)
                        ? self::absent()
                        : self::playerInfo($match->lineupPlayer($side, $position), $classifications)
                ) + ['position' => $position]
            ),
            $match->competition->format->positions($side),
        );
    }

    /**
     * Doubles pairs for the lineup box; only for the league, where they are chosen freely.
     *
     * @param array<string, int> $classifications by player id
     *
     * @return array<string, list<array{player: ?Player, classification: ?int, absent: bool}>>
     */
    private function doubles(TeamMatch $match, array $classifications): array
    {
        if (MatchFormat::League3v3 !== $match->competition->format) {
            return [];
        }

        foreach ($match->games as $game) {
            if ($game->type->playersPerSide() !== 2) {
                continue;
            }

            $pair = static fn(Side $side): array => array_pad(
                array_map(static fn(?Player $player): array => self::playerInfo(
                    $player,
                    $classifications,
                ), $game->playersOf($side)),
                length: 2,
                value: self::absent(),
            );

            return [Side::Home->value => $pair(Side::Home), Side::Away->value => $pair(Side::Away)];
        }

        return [];
    }

    /**
     * @param array<string, int> $classifications by player id
     *
     * @return array{player: ?Player, classification: ?int, absent: bool}
     */
    private static function playerInfo(?Player $player, array $classifications): array
    {
        if (null === $player) {
            return ['player' => null, 'classification' => null, 'absent' => false];
        }

        return [
            'player' => $player,
            'classification' => $classifications[$player->id->toRfc4122()] ?? null,
            'absent' => false,
        ];
    }

    /**
     * Nobody played ("nicht angetreten").
     *
     * @return array{player: null, classification: null, absent: true}
     */
    private static function absent(): array
    {
        return ['player' => null, 'classification' => null, 'absent' => true];
    }

    /**
     * @param array<string, int> $classifications by player id
     *
     * @return array{game: Game, home: list<array{player: ?Player, classification: ?int, absent: bool}>, away: list<array{player: ?Player, classification: ?int, absent: bool}>, sets: list<string>, walkover: ?Side}
     */
    private static function gameRow(Game $game, array $classifications): array
    {
        $players = static fn(Side $side): array => array_pad(
            array_map(static fn(?Player $player): array => self::playerInfo(
                $player,
                $classifications,
            ), $game->playersOf($side)),
            $game->type->playersPerSide(),
            self::absent(),
        );

        return [
            'game' => $game,
            'home' => $players(Side::Home),
            'away' => $players(Side::Away),
            'sets' => array_map('strval', $game->setScores()),
            // The side that did not play (shown as "(wo)" behind its player).
            'walkover' => GameStatus::Walkover === $game->status ? $game->winner()?->opponent() : null,
        ];
    }

    /**
     * @return array{balls: ?array{int, int}, sets: array{int, int}, games: array{int, int}}|null
     */
    private static function totals(TeamMatch $match): ?array
    {
        if ($match->games->isEmpty()) {
            return null;
        }

        $sets = [0, 0];
        $balls = [0, 0];
        $walkovers = [0, 0];
        $hasBalls = false;

        foreach ($match->games as $game) {
            $sets[0] += $game->homeSets;
            $sets[1] += $game->awaySets;

            if (GameStatus::Walkover === $game->status) {
                ++$walkovers[Side::Home === $game->winner() ? 0 : 1];
            }

            foreach ($game->setScores() as $set) {
                $hasBalls = true;
                $balls[0] += $set->home;
                $balls[1] += $set->away;
            }
        }

        // A walkover counts 33:0 balls – only when the balls are known (imported results: set counts only).
        $balls[0] += $walkovers[0] * MatchFormat::WALKOVER_BALLS;
        $balls[1] += $walkovers[1] * MatchFormat::WALKOVER_BALLS;

        return [
            'balls' => $hasBalls ? $balls : null,
            'sets' => $sets,
            'games' => [(int) $match->homeGames, (int) $match->awayGames],
        ];
    }
}
