<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * The open seasons of all regions as the replay's calendar (SPEC §2.9): which season a day belongs to.
 */
final readonly class ReplayCalendar
{
    /** @var list<ReplaySeason> by start */
    public array $seasons;

    /** @var array<string, list<array{ReplayGame, string}>> day => games with their season, by season order */
    public array $gamesByDay;

    /** @var array<string, array<string, string>> player id => ids of the seasons they play in */
    private array $seasonsOfPlayer;

    /**
     * @param list<ReplaySeason> $seasons
     */
    public function __construct(array $seasons)
    {
        usort(
            $seasons,
            static fn(ReplaySeason $a, ReplaySeason $b): int => [$a->startsOn, $a->id] <=> [$b->startsOn, $b->id],
        );
        $this->seasons = $seasons;
        $gamesByDay = [];
        $seasonsOfPlayer = [];

        foreach ($seasons as $season) {
            foreach ($season->games as $game) {
                $gamesByDay[$game->day->format('Y-m-d')][] = [$game, $season->id];
                $seasonsOfPlayer[$game->winner][$season->id] = $season->id;
                $seasonsOfPlayer[$game->loser][$season->id] = $season->id;
            }
        }

        $this->gamesByDay = $gamesByDay;
        $this->seasonsOfPlayer = $seasonsOfPlayer;
    }

    /**
     * The first day replayed: after the freeze, else the first season's first day (null without seasons).
     */
    public function firstDay(?ReplayFreeze $freeze): ?\DateTimeImmutable
    {
        if ([] === $this->seasons) {
            return null;
        }

        return null === $freeze ? $this->seasons[0]->startsOn : $freeze->frozenOn->modify('+1 day');
    }

    /**
     * The day itself if a season contains it, else the first day of the next season (null after the last one).
     */
    public function firstSeasonDayFrom(\DateTimeImmutable $day): ?\DateTimeImmutable
    {
        $next = null;

        foreach ($this->seasons as $season) {
            if ($season->contains($day)) {
                return $day;
            }

            if ($season->startsOn > $day && (null === $next || $season->startsOn < $next)) {
                $next = $season->startsOn;
            }
        }

        return $next;
    }

    /**
     * A season containing the day, preferably one the player plays in.
     */
    public function seasonOn(\DateTimeImmutable $day, string $player): ReplaySeason
    {
        $preferred = $this->seasonsOfPlayer[$player] ?? [];
        $containing = array_values(array_filter(
            $this->seasons,
            static fn(ReplaySeason $season): bool => $season->contains($day),
        ));

        foreach ($containing as $season) {
            if (array_key_exists($season->id, $preferred)) {
                return $season;
            }
        }

        return $containing[0] ?? throw new \LogicException('The day lies within no season.');
    }

    public function season(string $id): ReplaySeason
    {
        foreach ($this->seasons as $season) {
            if ($season->id === $id) {
                return $season;
            }
        }

        throw new \LogicException(sprintf('No season %s.', $id));
    }

    /**
     * The position of the season by start (to order a day's games).
     */
    public function order(string $id): int
    {
        foreach ($this->seasons as $index => $season) {
            if ($season->id === $id) {
                return $index;
            }
        }

        return PHP_INT_MAX;
    }

    /**
     * @return list<ReplaySeason> by end
     */
    public function byEnd(): array
    {
        $seasons = $this->seasons;
        usort($seasons, static fn(ReplaySeason $a, ReplaySeason $b): int => $a->endsOn <=> $b->endsOn);

        return $seasons;
    }
}
