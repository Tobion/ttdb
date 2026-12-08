<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\Side;
use App\Domain\Player\CurrentClassification;
use App\Entity\Classification;
use App\Entity\Game;
use App\Entity\GamePlayer;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\Team;
use App\Repository\ClassificationRepository;
use App\Repository\GameRepository;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\SeasonRepository;
use App\Repository\TeamRepository;

/**
 * Player page (SPEC §2.5): record per competition, teams and all games of a season (team and tournament games).
 */
final readonly class PlayerSeasonQuery
{
    public function __construct(
        private GameRepository $games,
        private SeasonRepository $seasons,
        private TeamRepository $teams,
        private PlayerRegistrationRepository $registrations,
        private ClassificationRepository $classifications,
        private CurrentClassification $currentClassification,
    ) {}

    /**
     * @return list<Season> seasons with data for the player, newest first
     */
    public function seasonsOf(Player $player): array
    {
        return $this->seasons->findForPlayer($player);
    }

    /**
     * @param list<Season> $seasons the result of {@see seasonsOf()}
     */
    public function forSeason(Player $player, Season $season, array $seasons): PlayerSeason
    {
        $rows = $this->gameRows($player, $season);
        $records = [];

        foreach (array_reverse($rows) as $row) {
            $competition = $row->competition();
            $key = $competition->id->toRfc4122();
            $records[$key] ??= new CompetitionRecord($competition);
            $records[$key]->add($row);
        }

        uasort(
            $records,
            static fn(CompetitionRecord $a, CompetitionRecord $b): int => (
                $a->competition->type->order() <=> $b->competition->type->order()
            ),
        );

        return new PlayerSeason(
            $player,
            $season,
            $seasons,
            $this->registrations->findFor($player, $season),
            $this->currentClassification->of($player, $season),
            array_values($records),
            $this->teamsOf($player, $season, $rows),
            $rows,
        );
    }

    /**
     * @return list<PlayerGameRow>
     */
    private function gameRows(Player $player, Season $season): array
    {
        $games = [
            ...$this->games->findPlayedBy($player, $season),
            ...$this->games->findTournamentGamesOf($player, $season),
        ];
        $opponents = [];

        foreach ($games as $game) {
            foreach ($game->players as $gamePlayer) {
                if (!(null !== $gamePlayer->player && !$gamePlayer->player->id->equals($player->id))) {
                    continue;
                }

                $opponents[$gamePlayer->player->id->toRfc4122()] = $gamePlayer->player;
            }
        }

        $classifications = $this->classifications->findForPlayers(array_values($opponents), $season);
        $rows = [];

        foreach ($games as $game) {
            $row = self::row($player, $game, $season, $classifications);

            if (null !== $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param list<Classification> $classifications of the opponents in the season
     */
    private static function row(Player $player, Game $game, Season $season, array $classifications): ?PlayerGameRow
    {
        $mine = array_find(
            $game->players->toArray(),
            static fn(GamePlayer $gamePlayer): bool => true === $gamePlayer->player?->id->equals($player->id),
        );

        if (!$mine instanceof GamePlayer) {
            return null;
        }

        $side = $mine->side;
        $match = $game->match;
        $group = $game->tournamentGroup;
        $partners = array_values(array_filter(
            $game->playersOf($side),
            static fn(?Player $other): bool => !(true === $other?->id->equals($player->id)),
        ));
        $doubles = $game->type->playersPerSide() === 2;
        $day = $season->clampDate(
            $match->scheduledAt ?? $group->scheduledAt ?? $group?->round->weekFrom ?? $season->startsOn,
        );
        $won = $game->winner() === $side;
        $own = static fn(int $home, int $away): string => Side::Home === $side
            ? $home . ':' . $away
            : $away . ':' . $home;

        return new PlayerGameRow(
            game: $game,
            ownTeam: Side::Home === $side ? $match?->homeTeam : $match?->awayTeam,
            opponentTeam: Side::Home === $side ? $match?->awayTeam : $match?->homeTeam,
            doubles: $doubles,
            partner: $partners[0] ?? null,
            partnerAbsent: $doubles && [] === $partners,
            opponents: array_map(static fn(?Player $opponent): array => [
                'player' => $opponent,
                'classification' => null === $opponent ? null : self::effective($opponent, $day, $classifications),
            ], $game->playersOf($side->opponent())),
            won: $won,
            sets: $own($game->homeSets, $game->awaySets),
            setScores: array_map(static fn($set): string => $own($set->home, $set->away), $game->setScores()),
        );
    }

    /**
     * The classification in effect on the day: the latest decision among those already valid (same rule
     * as {@see ClassificationRepository::findEffective()}).
     *
     * @param list<Classification> $classifications
     */
    private static function effective(Player $player, \DateTimeImmutable $day, array $classifications): ?int
    {
        $valid = array_filter(
            $classifications,
            static fn(Classification $classification): bool => (
                $classification->player->id->equals($player->id)
                && $classification->validFrom <= $day
            ),
        );
        usort(
            $valid,
            static fn(Classification $a, Classification $b): int => (
                [$b->setAt, $b->id->toRfc4122()] <=> [$a->setAt, $a->id->toRfc4122()]
            ),
        );

        return ($valid[0] ?? null)?->value;
    }

    /**
     * Teams the player is a regular player of, plus teams they played for (as substitute).
     *
     * @param list<PlayerGameRow> $rows
     *
     * @return list<array{team: Team, regular: bool, matches: int}>
     */
    private function teamsOf(Player $player, Season $season, array $rows): array
    {
        $matches = [];
        $teams = [];

        foreach ($rows as $row) {
            if (null === $row->ownTeam) {
                continue;
            }

            $id = $row->ownTeam->id->toRfc4122();
            $teams[$id] = $row->ownTeam;
            $matches[$id][$row->occasion()->id->toRfc4122()] = true;
        }

        $regular = [];

        foreach ($this->teams->findRegularTeamsOf($player, $season) as $team) {
            $id = $team->id->toRfc4122();
            $teams[$id] = $team;
            $regular[$id] = true;
        }

        $result = [];

        foreach ($teams as $id => $team) {
            $result[] = [
                'team' => $team,
                'regular' => array_key_exists($id, $regular),
                'matches' => count($matches[$id] ?? []),
            ];
        }

        usort(
            $result,
            static fn(array $a, array $b): int => (
                [$b['regular'], $b['team']->competition->type->value, $b['matches']] <=> [
                    $a['regular'],
                    $a['team']->competition->type->value,
                    $a['matches'],
                ]
            ),
        );

        return $result;
    }
}
