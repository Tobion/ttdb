<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Match\GameStatus;
use App\Domain\Rating\Elo;
use App\Entity\Player;
use App\Entity\Season;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The Elo points a player won or lost per team match or tournament group (SPEC §2.5), for the player page.
 * Normally the player has one occasion on a day: then it is exactly the day's change of the rating history.
 * With several on the same day – also in another region's season (SPEC §2.9) – each gets the changes of its
 * singles, calculated with both players' ratings from the start of the day (as the replay does). The history is
 * looked up by day, whichever season the day belongs to.
 */
final readonly class PlayerEloChanges
{
    public function __construct(
        private Connection $connection,
    ) {}

    /**
     * @param list<PlayerGameRow> $rows the player's games of the season
     *
     * @return array<string, int> occasion id (team match or tournament group) => Elo change
     */
    public function of(Player $player, Season $season, array $rows): array
    {
        /** @var array<string, array<string, list<PlayerGameRow>>> $byDay day => occasion id => rated singles */
        $byDay = [];
        $opponents = [$player->id->toRfc4122()];

        foreach ($rows as $row) {
            $opponent = $row->opponents[0]['player'] ?? null;

            if ($row->doubles || null === $opponent || !$row->counts() || GameStatus::Played !== $row->game->status) {
                continue;
            }

            $day = self::day($row, $season);
            $byDay[$day][$row->occasion()->id->toRfc4122()][] = $row;
            $opponents[] = $opponent->id->toRfc4122();
        }

        if ([] === $byDay) {
            return [];
        }

        $ratings = $this->ratings(array_values(array_unique($opponents)), $season);
        $own = $player->id->toRfc4122();
        $changes = [];

        foreach ($byDay as $day => $occasions) {
            $mine = $ratings[$own][$day] ?? null;

            if (null === $mine) {
                continue;
            }

            // All of the day's rated singles in this one occasion (none in another region that day).
            if (1 === count($occasions) && count($occasions[array_key_first($occasions)]) === $mine['games']) {
                $changes[array_key_first($occasions)] = $mine['rating'] - $mine['before'];

                continue;
            }

            foreach ($occasions as $occasion => $singles) {
                $change = 0.0;

                foreach ($singles as $row) {
                    $opponent = $ratings[$row->opponents[0]['player']?->id->toRfc4122() ?? ''][$day]['before'] ?? null;

                    if (null !== $opponent) {
                        $change += $row->won
                            ? Elo::gain($mine['before'], $opponent)
                            : -Elo::gain($opponent, $mine['before']);
                    }
                }

                $changes[$occasion] = (int) round($change);
            }
        }

        return $changes;
    }

    /**
     * The day a game counts on – the rule of {@see \App\Domain\Rating\RatingReplayLoader}.
     */
    private static function day(PlayerGameRow $row, Season $season): string
    {
        $at = $row->game->match->scheduledAt ?? $row->game->tournamentGroup?->scheduledAt;
        $day = null === $at
            ? $season->startsOn
            : new \DateTimeImmutable($at->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d'));

        return min(max($day, $season->startsOn), $season->endsOn)->format('Y-m-d');
    }

    /**
     * @param list<string> $players
     *
     * @return array<string, array<string, array{before: int, rating: int, games: int}>> player id => day => ratings
     */
    private function ratings(array $players, Season $season): array
    {
        $ratings = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT player_id, day, rating_before, rating, games FROM rating_day
            WHERE player_id IN (:players) AND day BETWEEN :from AND :to',
            [
                'players' => $players,
                'from' => $season->startsOn->format('Y-m-d'),
                'to' => $season->endsOn->format('Y-m-d'),
            ],
            ['players' => ArrayParameterType::STRING],
        ) as $row) {
            $ratings[(string) $row['player_id']][(string) $row['day']] = [
                'before' => (int) $row['rating_before'],
                'rating' => (int) $row['rating'],
                'games' => (int) $row['games'],
            ];
        }

        return $ratings;
    }
}
