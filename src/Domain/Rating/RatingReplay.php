<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * Replays the open seasons of all regions day by day, as one timeline (SPEC §2.5, §2.9; pure):
 *
 * - All singles of a day use both players' ratings from the start of the day; a player's changes of the
 *   day are summed and applied at its end. Ratings are carried with decimals; the history is rounded.
 * - A player without a rating starts with the starting Elo of the classification in effect on their first
 *   day (the lowest classification without one), by the Elo ranges of the season the day belongs to.
 * - A classification entry with "reset rating" sets the rating to its starting Elo on the day it takes
 *   effect ("valid from"; between seasons the first day of the next season, at the earliest the first day
 *   replayed) – before that day's games, also without games that day. Each entry resets once; an entry valid
 *   by the frozen day and set before the freeze is part of the frozen ratings.
 * - Classifications are global: the history of all regions applies.
 * - Each day of a player belongs to a season (the history's season): the season of their first game that day,
 *   else a season containing the day in which they play, else any season containing it.
 */
final class RatingReplay
{
    /** @var list<RatingDayResult> */
    public private(set) array $days = [];

    /**
     * @var array<string, array<string, float>> season id => player id => rating at the end of the season's last
     *      day (over all regions' games up to then)
     */
    public private(set) array $endRatings = [];

    /** @var array<string, float> player id => rating */
    private array $ratings;

    /**
     * @param array<string, int|float> $startingRatings player id => frozen rating
     */
    private function __construct(
        array $startingRatings,
        private readonly ReplayCalendar $calendar,
        private readonly ReplayClassifications $classifications,
    ) {
        $this->ratings = array_map(floatval(...), $startingRatings);
    }

    /**
     * @param array<string, int|float> $startingRatings player id => rating frozen at the freeze
     * @param list<ReplaySeason> $seasons the open seasons (any region), their games after the freeze
     * @param list<ReplayClassification> $classifications the classification history (all players)
     */
    public static function run(
        array $startingRatings,
        array $seasons,
        array $classifications = [],
        ?ReplayFreeze $freeze = null,
    ): self {
        $calendar = new ReplayCalendar($seasons);
        $replay = new self($startingRatings, $calendar, new ReplayClassifications($classifications));
        $firstDay = $calendar->firstDay($freeze);

        if (null !== $firstDay) {
            $replay->replay($calendar->gamesByDay, $replay->classifications->resetDays($calendar, $firstDay, $freeze));
        }

        return $replay;
    }

    /**
     * @param array<string, list<array{ReplayGame, string}>> $gamesByDay
     * @param array<string, list<string>> $resetDays
     */
    private function replay(array $gamesByDay, array $resetDays): void
    {
        $days = array_unique([...array_keys($gamesByDay), ...array_keys($resetDays)]);
        sort($days);
        $pendingEnds = $this->calendar->byEnd();

        foreach ($days as $day) {
            $date = new \DateTimeImmutable($day);

            while ([] !== $pendingEnds && $pendingEnds[0]->endsOn < $date) {
                $this->endRatings[array_shift($pendingEnds)->id] = $this->ratings;
            }

            $this->day($date, $gamesByDay[$day] ?? [], $resetDays[$day] ?? []);
        }

        foreach ($pendingEnds as $season) {
            $this->endRatings[$season->id] = $this->ratings;
        }
    }

    /**
     * @param list<array{ReplayGame, string}> $games with their season
     * @param list<string> $resetPlayers
     */
    private function day(\DateTimeImmutable $day, array $games, array $resetPlayers): void
    {
        usort($games, fn(array $a, array $b): int => $this->calendar->order($a[1]) <=> $this->calendar->order($b[1]));
        $seasonOf = [];

        foreach ($games as [$game, $season]) {
            $seasonOf[$game->winner] ??= $this->calendar->season($season);
            $seasonOf[$game->loser] ??= $this->calendar->season($season);
        }

        foreach ($resetPlayers as $player) {
            $seasonOf[$player] ??= $this->calendar->seasonOn($day, $player);
        }

        $reset = $this->startDay($day, $seasonOf);
        $this->playDay($day, array_map(static fn(array $game): ReplayGame => $game[0], $games), $seasonOf, $reset);
    }

    /**
     * Applies resets taking effect on the day and gives new players their starting rating.
     *
     * @param array<string, ReplaySeason> $seasonOf the day's players
     *
     * @return array<string, true> players whose rating was reset
     */
    private function startDay(\DateTimeImmutable $day, array $seasonOf): array
    {
        $reset = [];

        foreach ($seasonOf as $player => $season) {
            $effective = $this->classifications->effectiveOn($player, $day);
            $value = $effective->value ?? $season->ranges->lowest();

            if ($this->classifications->takeReset($effective)) {
                $this->ratings[$player] = (float) $season->ranges->startingElo($value);
                $reset[$player] = true;

                continue;
            }

            $this->ratings[$player] ??= (float) $season->ranges->startingElo($value);
        }

        return $reset;
    }

    /**
     * Applies the day's games with the ratings from the start of the day and records the day.
     *
     * @param list<ReplayGame> $games
     * @param array<string, ReplaySeason> $seasonOf
     * @param array<string, true> $reset
     */
    private function playDay(\DateTimeImmutable $day, array $games, array $seasonOf, array $reset): void
    {
        $before = $this->ratings;
        /** @var array<string, int> $played */
        $played = [];
        /** @var array<string, int> $wins */
        $wins = [];

        foreach ($games as $game) {
            $gain = Elo::gain($before[$game->winner], $before[$game->loser]);
            $this->ratings[$game->winner] += $gain;
            $this->ratings[$game->loser] -= $gain;
            $played[$game->winner] = ($played[$game->winner] ?? 0) + 1;
            $played[$game->loser] = ($played[$game->loser] ?? 0) + 1;
            $wins[$game->winner] = ($wins[$game->winner] ?? 0) + 1;
        }

        foreach (array_unique([...array_keys($played), ...array_keys($reset)]) as $player) {
            $this->days[] = new RatingDayResult(
                $player,
                $seasonOf[$player]->id,
                $day,
                $played[$player] ?? 0,
                $wins[$player] ?? 0,
                (int) round($before[$player]),
                (int) round($this->ratings[$player]),
                array_key_exists($player, $reset),
            );
        }
    }
}
