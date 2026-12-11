<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * Replays seasons day by day (SPEC §2.5, pure):
 *
 * - All singles of a day use both players' ratings from the start of the day; a player's changes of the
 *   day are summed and applied at its end. Ratings are carried with decimals; the history is rounded.
 * - A player without a rating starts with the starting Elo of the classification in effect on their first
 *   day (the lowest classification without one).
 * - A classification entry with "reset rating" sets the rating to its starting Elo on the day it takes
 *   effect ("valid from", at the earliest the season's first day) – before that day's games, also without
 *   games that day. Each entry resets once.
 * - Ratings carry over from one season to the next.
 */
final class RatingReplay
{
    /** @var list<RatingDayResult> */
    public private(set) array $days = [];

    /** @var array<string, array<string, float>> season id => player id => rating at the end of the season */
    public private(set) array $endRatings = [];

    /** @var array<string, float> player id => rating */
    private array $ratings;

    /** @var array<string, true> classification ids whose reset has been applied */
    private array $appliedResets = [];

    /**
     * @param array<string, int|float> $startingRatings player id => rating at the start of the first season
     */
    private function __construct(array $startingRatings)
    {
        $this->ratings = array_map(floatval(...), $startingRatings);
    }

    /**
     * @param array<string, int|float> $startingRatings player id => rating at the start of the first season
     * @param list<ReplaySeason> $seasons in chronological order
     */
    public static function run(array $startingRatings, array $seasons): self
    {
        $replay = new self($startingRatings);

        foreach ($seasons as $season) {
            $replay->season($season);
        }

        return $replay;
    }

    private function season(ReplaySeason $season): void
    {
        /** @var array<string, list<ReplayClassification>> $entries */
        $entries = [];
        /** @var array<string, list<string>> $resetDays day => players with a reset entry valid from then */
        $resetDays = [];

        foreach ($season->classifications as $entry) {
            $entries[$entry->player][] = $entry;

            if ($entry->resetsRating && $entry->validFrom <= $season->endsOn) {
                $resetDays[max($entry->validFrom, $season->startsOn)->format('Y-m-d')][] = $entry->player;
            }
        }

        /** @var array<string, list<ReplayGame>> $gamesByDay */
        $gamesByDay = [];

        foreach ($season->games as $game) {
            $gamesByDay[$game->day->format('Y-m-d')][] = $game;
        }

        $days = array_unique([...array_keys($gamesByDay), ...array_keys($resetDays)]);
        sort($days);

        foreach ($days as $day) {
            $date = new \DateTimeImmutable($day);
            $games = $gamesByDay[$day] ?? [];
            $reset = $this->startDay($season, $date, $games, $resetDays[$day] ?? [], $entries);
            $this->playDay($season->id, $date, $games, $reset);
        }

        $this->endRatings[$season->id] = $this->ratings;
    }

    /**
     * Applies resets taking effect on the day and gives new players their starting rating.
     *
     * @param list<ReplayGame> $games
     * @param list<string> $resetCandidates
     * @param array<string, list<ReplayClassification>> $entries
     *
     * @return array<string, true> players whose rating was reset
     */
    private function startDay(
        ReplaySeason $season,
        \DateTimeImmutable $day,
        array $games,
        array $resetCandidates,
        array $entries,
    ): array {
        $players = $resetCandidates;

        foreach ($games as $game) {
            $players[] = $game->winner;
            $players[] = $game->loser;
        }

        $reset = [];

        foreach (array_unique($players) as $player) {
            $effective = ReplayClassification::effectiveOn($day, $entries[$player] ?? []);
            $value = $effective->value ?? $season->ranges->lowest();

            if ($this->resets($effective)) {
                $this->appliedResets[$effective->id ?? ''] = true;
                $this->ratings[$player] = (float) $season->ranges->startingElo($value);
                $reset[$player] = true;

                continue;
            }

            $this->ratings[$player] ??= (float) $season->ranges->startingElo($value);
        }

        return $reset;
    }

    private function resets(?ReplayClassification $effective): bool
    {
        return (
            null !== $effective
            && $effective->resetsRating
            && !array_key_exists($effective->id, $this->appliedResets)
        );
    }

    /**
     * Applies the day's games with the ratings from the start of the day and records the day.
     *
     * @param list<ReplayGame> $games
     * @param array<string, true> $reset
     */
    private function playDay(string $season, \DateTimeImmutable $day, array $games, array $reset): void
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
                $season,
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
