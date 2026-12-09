<?php

declare(strict_types=1);

namespace App\Domain\Cup;

/**
 * How far a team got in a cup bracket (club page): its final placement once decided – 1./2. by the final,
 * 3./4. by the match for 3rd place – else the furthest round it reached, and whether it is out.
 */
final readonly class CupProgress
{
    private function __construct(
        /** Final placement (1–4), null while open. */
        public ?int $place,
        /** Furthest round reached (1 = first round). */
        public int $round,
        /** Number of rounds of the bracket (the last one is the final). */
        public int $rounds,
        /** Lost in that round. */
        public bool $out,
    ) {}

    /**
     * @param list<array{round: int, slot: int, home: ?string, away: ?string, finished: bool, homeGames: ?int, awayGames: ?int}> $matches
     *     the category's bracket matches (teams by id)
     */
    public static function of(string $team, array $matches): ?self
    {
        $rounds = max([0, ...array_map(static fn(array $match): int => $match['round'], $matches)]);
        $own = array_values(array_filter(
            $matches,
            static fn(array $match): bool => $team === $match['home'] || $team === $match['away'],
        ));

        if ([] === $own) {
            return null;
        }

        $round = 0;
        $out = false;

        foreach ($own as $match) {
            $won = self::won($team, $match);

            if ($rounds === $match['round'] && null !== $won) {
                // Final (slot 0): 1./2.; match for 3rd place (slot 1): 3./4.
                $place = (0 === $match['slot'] ? 1 : 3) + ($won ? 0 : 1);

                return new self($place, $rounds, $rounds, !$won);
            }

            // Waiting for the match for 3rd place: the semi-final was the furthest round.
            $reached = $rounds === $match['round'] && 1 === $match['slot'] ? $rounds - 1 : $match['round'];

            if ($reached >= $round) {
                $out = $reached > $round ? false === $won : $out || false === $won;
                $round = $reached;
            }
        }

        return new self(null, $round, $rounds, $out);
    }

    /**
     * The badge: the placement ("1.") or the round reached ("1/8", "1/4", "1/2", "Final").
     */
    public function badge(): string
    {
        if (null !== $this->place) {
            return $this->place . '.';
        }

        $before = $this->rounds - $this->round;

        return 0 === $before ? 'Final' : '1/' . (2 ** $before);
    }

    /**
     * @param array{round: int, slot: int, home: ?string, away: ?string, finished: bool, homeGames: ?int, awayGames: ?int} $match
     *
     * @return ?bool null while undecided
     */
    private static function won(string $team, array $match): ?bool
    {
        if (!$match['finished'] || $match['homeGames'] === $match['awayGames']) {
            return null;
        }

        return (int) $match['homeGames'] > (int) $match['awayGames'] === ($team === $match['home']);
    }
}
