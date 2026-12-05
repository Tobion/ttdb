<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\GameStatus;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use App\Entity\Game;
use App\Entity\MatchScheduleChange;
use App\Entity\Player;
use App\Entity\TeamMatch;
use App\Repository\ClassificationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Read model of the match report page (SPEC §2.2.1).
 */
final readonly class MatchReportQuery
{
    public function __construct(
        private ClassificationRepository $classifications,
        private EntityManagerInterface $entityManager,
    ) {}

    public function forMatch(TeamMatch $match): MatchReportView
    {
        return new MatchReportView(
            match: $match,
            lineups: [
                Side::Home->value => $this->lineup($match, Side::Home),
                Side::Away->value => $this->lineup($match, Side::Away),
            ],
            doubles: $this->doubles($match),
            games: array_values(array_map(self::gameRow(...), $match->games->toArray())),
            totals: self::totals($match),
            scheduleChanges: $this->entityManager->getRepository(MatchScheduleChange::class)->findBy([
                'match' => $match,
            ], ['changedAt' => 'ASC']),
        );
    }

    /**
     * @return list<array{position: string, player: ?Player, classification: ?int, absent: bool}>
     */
    private function lineup(TeamMatch $match, Side $side): array
    {
        if ($match->games->isEmpty()) {
            return [];
        }

        return array_map(
            fn(string $position): array => (
                (
                    $match->isPositionEmpty($side, $position)
                        ? self::absent()
                        : $this->playerInfo($match, $match->lineupPlayer($side, $position))
                ) + ['position' => $position]
            ),
            $match->competition->format->positions($side),
        );
    }

    /**
     * Doubles pairs for the lineup box; only for the league, where they are chosen freely.
     *
     * @return array<string, list<array{player: ?Player, classification: ?int, absent: bool}>>
     */
    private function doubles(TeamMatch $match): array
    {
        if (MatchFormat::League3v3 !== $match->competition->format) {
            return [];
        }

        foreach ($match->games as $game) {
            if ($game->type->playersPerSide() !== 2) {
                continue;
            }

            $pair = fn(Side $side): array => array_pad(
                array_map(fn(?Player $player): array => $this->playerInfo($match, $player), $game->playersOf($side)),
                length: 2,
                value: self::absent(),
            );

            return [Side::Home->value => $pair(Side::Home), Side::Away->value => $pair(Side::Away)];
        }

        return [];
    }

    /**
     * @return array{player: ?Player, classification: ?int, absent: bool}
     */
    private function playerInfo(TeamMatch $match, ?Player $player): array
    {
        if (null === $player) {
            return ['player' => null, 'classification' => null, 'absent' => false];
        }

        $season = $match->competition->season;
        $classification = $this->classifications->findEffective(
            $player,
            $season,
            $season->clampDate($match->scheduledAt ?? new \DateTimeImmutable()),
        );

        return [
            'player' => $player,
            'classification' => $classification?->value,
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
     * @return array{game: Game, home: list<array{player: ?Player, absent: bool}>, away: list<array{player: ?Player, absent: bool}>, sets: list<string>, walkover: ?Side}
     */
    private static function gameRow(Game $game): array
    {
        $players = static fn(Side $side): array => array_pad(
            array_map(static fn(?Player $player): array => [
                'player' => $player,
                'absent' => false,
            ], $game->playersOf($side)),
            $game->type->playersPerSide(),
            ['player' => null, 'absent' => true],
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
        $hasBalls = false;

        foreach ($match->games as $game) {
            $sets[0] += $game->homeSets;
            $sets[1] += $game->awaySets;

            foreach ($game->setScores() as $set) {
                $hasBalls = true;
                $balls[0] += $set->home;
                $balls[1] += $set->away;
            }
        }

        return [
            'balls' => $hasBalls ? $balls : null,
            'sets' => $sets,
            'games' => [(int) $match->homeGames, (int) $match->awayGames],
        ];
    }
}
