<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Rating\Elo;

/**
 * Career stats of a player across all seasons (SPEC §2.5), computed from the counted games: Elo
 * performance, best win and worst loss, deciding sets, comebacks and the closest game (only with set
 * scores), longest winning streak, doubles, head-to-head and doubles partner.
 */
final readonly class CareerStats
{
    /**
     * @param list<CareerGame> $games in chronological order
     */
    public function __construct(
        public array $games,
        /** @var ?array{rating: int, day: \DateTimeImmutable} */
        public ?array $highest = null,
    ) {}

    /**
     * @return list<CareerGame>
     */
    public function singles(): array
    {
        return array_values(array_filter($this->games, static fn(CareerGame $game): bool => !$game->doubles));
    }

    /**
     * @return list<CareerGame>
     */
    public function doubles(): array
    {
        return array_values(array_filter($this->games, static fn(CareerGame $game): bool => $game->doubles));
    }

    public function seasons(): int
    {
        return count(array_unique(array_map(static fn(CareerGame $game): string => $game->season, $this->games)));
    }

    public function first(): ?CareerGame
    {
        return $this->games[0] ?? null;
    }

    public function last(): ?CareerGame
    {
        return $this->games[count($this->games) - 1] ?? null;
    }

    /**
     * @return array{int, int} sets won and lost in singles
     */
    public function singlesSets(): array
    {
        $won = 0;
        $lost = 0;

        foreach ($this->singles() as $game) {
            $won += $game->ownSets;
            $lost += $game->opponentSets;
        }

        return [$won, $lost];
    }

    /**
     * @param list<CareerGame> $games
     *
     * @return array{int, int} won, lost
     */
    public static function record(array $games): array
    {
        $won = count(array_filter($games, static fn(CareerGame $game): bool => $game->won()));

        return [$won, count($games) - $won];
    }

    /**
     * Singles won compared with what the Elo ratings predicted (sum of the expected scores).
     *
     * @return ?array{wins: int, expected: float, games: int}
     */
    public function eloPerformance(): ?array
    {
        $rated = array_values(array_filter($this->games, static fn(CareerGame $game): bool => $game->rated()));

        if ([] === $rated) {
            return null;
        }

        $expected = 0.0;

        foreach ($rated as $game) {
            $expected += Elo::expected((float) $game->ownRating, (float) $game->opponentRating);
        }

        return ['wins' => self::record($rated)[0], 'expected' => $expected, 'games' => count($rated)];
    }

    /**
     * The win against the opponent with the highest rating relative to the player's.
     */
    public function bestWin(): ?CareerGame
    {
        return self::extreme(
            $this->rated(won: true),
            static fn(CareerGame $game): int => (int) $game->opponentRating - (int) $game->ownRating,
        );
    }

    /**
     * The loss against the opponent with the lowest rating relative to the player's.
     */
    public function worstLoss(): ?CareerGame
    {
        return self::extreme(
            $this->rated(won: false),
            static fn(CareerGame $game): int => (int) $game->ownRating - (int) $game->opponentRating,
        );
    }

    /**
     * @return list<CareerGame> singles decided in the last set (3:2 / 2:3)
     */
    public function deciding(): array
    {
        return array_values(array_filter($this->singles(), static fn(CareerGame $game): bool => $game->deciding()));
    }

    /**
     * @return list<CareerGame> singles with set scores (only those entered in this app)
     */
    public function withSetScores(): array
    {
        return array_values(array_filter($this->singles(), static fn(CareerGame $game): bool => [] !== $game->sets));
    }

    /**
     * @return list<CareerGame>
     */
    public function comebacks(): array
    {
        return array_values(array_filter($this->withSetScores(), static fn(
            CareerGame $game,
        ): bool => $game->comeback()));
    }

    /**
     * The closest single: most sets, then the smallest point difference over all sets, then the most points.
     */
    public function closest(): ?CareerGame
    {
        return self::extreme($this->withSetScores(), static function (CareerGame $game): int {
            $difference = 0;
            $points = 0;

            foreach ($game->sets as [$own, $opponent]) {
                $difference += abs($own - $opponent);
                $points += $own + $opponent;
            }

            return (count($game->sets) * 1_000_000) - ($difference * 1_000) + $points;
        });
    }

    /**
     * @return ?array{length: int, from: CareerGame, to: CareerGame} the most singles won in a row
     */
    public function longestStreak(): ?array
    {
        $best = null;
        $current = [];

        foreach ($this->singles() as $game) {
            if (!$game->won()) {
                $current = [];

                continue;
            }

            $current[] = $game;

            if (null === $best || count($current) > $best['length']) {
                $best = ['length' => count($current), 'from' => $current[0], 'to' => $game];
            }
        }

        return $best;
    }

    /**
     * Singles per opponent, the most frequent first.
     *
     * @return list<array{person: CareerPerson, games: int, wins: int, losses: int}>
     */
    public function opponents(): array
    {
        return self::byPerson($this->singles(), static fn(CareerGame $game): ?CareerPerson => $game->opponent());
    }

    /**
     * @return ?array{person: CareerPerson, games: int, wins: int, losses: int}
     */
    public function mostFrequentOpponent(): ?array
    {
        return $this->opponents()[0] ?? null;
    }

    /**
     * The opponent the player lost to most often (at least twice).
     *
     * @return ?array{person: CareerPerson, games: int, wins: int, losses: int}
     */
    public function toughestOpponent(): ?array
    {
        return self::top($this->opponents(), 'losses', 'wins');
    }

    /**
     * The opponent the player beat most often (at least twice).
     *
     * @return ?array{person: CareerPerson, games: int, wins: int, losses: int}
     */
    public function favouriteOpponent(): ?array
    {
        return self::top($this->opponents(), 'wins', 'losses');
    }

    /**
     * @return ?array{person: CareerPerson, games: int, wins: int, losses: int}
     */
    public function partner(): ?array
    {
        return (
            self::byPerson($this->doubles(), static fn(CareerGame $game): ?CareerPerson => $game->partner)[0] ?? null
        );
    }

    /**
     * @return list<CareerGame>
     */
    private function rated(bool $won): array
    {
        return array_values(array_filter(
            $this->games,
            static fn(CareerGame $game): bool => $game->rated() && $game->won() === $won,
        ));
    }

    /**
     * The game with the highest key (the latest one on a tie).
     *
     * @param list<CareerGame> $games
     * @param \Closure(CareerGame): int $key
     */
    private static function extreme(array $games, \Closure $key): ?CareerGame
    {
        $best = null;
        $bestKey = null;

        foreach ($games as $game) {
            $value = $key($game);

            if (null === $bestKey || $value >= $bestKey) {
                $best = $game;
                $bestKey = $value;
            }
        }

        return $best;
    }

    /**
     * @param list<CareerGame> $games
     * @param \Closure(CareerGame): ?CareerPerson $person
     *
     * @return list<array{person: CareerPerson, games: int, wins: int, losses: int}>
     */
    private static function byPerson(array $games, \Closure $person): array
    {
        $result = [];

        foreach ($games as $game) {
            $other = $person($game);

            if (null === $other) {
                continue;
            }

            $entry = $result[$other->id] ?? ['person' => $other, 'games' => 0, 'wins' => 0, 'losses' => 0];
            ++$entry['games'];
            $game->won() ? ++$entry['wins'] : ++$entry['losses'];
            $result[$other->id] = $entry;
        }

        $result = array_values($result);
        usort($result, static fn(array $a, array $b): int => [$b['games'], $b['wins']] <=> [$a['games'], $a['wins']]);

        return $result;
    }

    /**
     * @param list<array{person: CareerPerson, games: int, wins: int, losses: int}> $opponents
     * @param 'wins'|'losses' $by
     * @param 'wins'|'losses' $then fewer is better on a tie
     *
     * @return ?array{person: CareerPerson, games: int, wins: int, losses: int}
     */
    private static function top(array $opponents, string $by, string $then): ?array
    {
        $candidates = array_values(array_filter($opponents, static fn(array $o): bool => $o[$by] >= 2));
        usort($candidates, static fn(array $a, array $b): int => [$b[$by], $a[$then]] <=> [$a[$by], $b[$then]]);

        return $candidates[0] ?? null;
    }
}
