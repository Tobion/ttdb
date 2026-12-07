<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Schedule;

use App\Domain\Schedule\RoundRobinGenerator;
use App\Domain\Schedule\ScheduleTeam;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RoundRobinGeneratorTest extends TestCase
{
    /**
     * @return iterable<string, array{int}>
     */
    public static function teamCounts(): iterable
    {
        foreach (range(2, 10) as $count) {
            yield $count . ' teams' => [$count];
        }
    }

    #[Test]
    #[DataProvider('teamCounts')]
    public function everyTeamMeetsEveryOtherOncePerHalfAndPlaysOncePerRound(int $count): void
    {
        $plan = RoundRobinGenerator::generate(self::teams(array_map(
            static fn(int $seed): string => 'club' . intdiv($seed + 1, 3),
            range(1, $count),
        )));

        $rounds = ($count % 2) === 0 ? $count - 1 : $count;
        self::assertCount($rounds, $plan->rounds);
        $pairs = [];

        foreach ($plan->rounds as $index => $round) {
            $teams = array_merge(...$round);
            self::assertSame($teams, array_unique($teams), 'one match per team and round');
            self::assertCount($count - ($count % 2), $teams);

            if (1 === ($count % 2)) {
                self::assertNotNull($plan->byes[$index]);
                self::assertNotContains($plan->byes[$index], $teams);
            }

            foreach ($round as [$home, $away]) {
                $pairs[] = min($home, $away) . '-' . max($home, $away);
            }
        }

        self::assertCount(intdiv($count * ($count - 1), num2: 2), $pairs);
        self::assertSame($pairs, array_unique($pairs), 'every pair once per half');

        if (1 === ($count % 2)) {
            self::assertCount($count, array_unique($plan->byes), 'every team has one bye');
        }
    }

    #[Test]
    #[DataProvider('teamCounts')]
    public function homeAndAwayAreBalanced(int $count): void
    {
        $plan = RoundRobinGenerator::generate(self::teams(array_map(strval(...), range(1, $count))));
        $homes = array_count_values(array_map(
            static fn(array $match): string => $match[0],
            array_merge(...$plan->rounds),
        ));
        $games = $count - 1;

        foreach (range(1, $count) as $seed) {
            $home = $homes['t' . $seed] ?? 0;
            self::assertGreaterThanOrEqual(intdiv($games, 2), $home, 't' . $seed);
            self::assertLessThanOrEqual(intdiv($games + 1, 2), $home, 't' . $seed);
        }
    }

    #[Test]
    public function secondHalfHasTheSameRoundsWithHomeAndAwaySwapped(): void
    {
        $plan = RoundRobinGenerator::generate(self::teams(['a', 'b', 'c', 'd']));
        $both = $plan->bothHalves();

        self::assertCount(6, $both);
        self::assertSame(
            array_map(static fn(array $round): array => array_map(static fn(array $m): array => [
                $m[1],
                $m[0],
            ], $round), $plan->rounds),
            array_slice($both, 3),
        );
    }

    #[Test]
    public function teamsOfTheSameClubPlayFirstAndSeedNeighboursLast(): void
    {
        // Seeds 2 and 6 belong to one club, all others to different clubs.
        $plan = RoundRobinGenerator::generate(self::teams(['a', 'x', 'b', 'c', 'd', 'x']));

        self::assertContains(['t2', 't6'], self::unordered($plan->rounds[0]));
        self::assertEqualsCanonicalizing([['t1', 't2'], ['t3', 't4'], ['t5', 't6']], self::unordered($plan->rounds[4]));
        self::assertSame([], $plan->unmetSeedPairs);
    }

    #[Test]
    public function threeTeamsOfAClubPlayEachOtherInTheFirstThreeRounds(): void
    {
        $plan = RoundRobinGenerator::generate(self::teams(['x', 'a', 'x', 'b', 'x', 'c']));

        $clubPairs = [['t1', 't3'], ['t1', 't5'], ['t3', 't5']];
        $early = array_merge(...array_map(self::unordered(...), array_slice($plan->rounds, 0, 3)));

        foreach ($clubPairs as $pair) {
            self::assertContains($pair, $early);
        }
    }

    #[Test]
    public function clubRuleWinsOverTheSeedRule(): void
    {
        // Seeds 3 and 4 are of the same club: they play in round 1, the last round takes other pairs.
        $plan = RoundRobinGenerator::generate(self::teams(['a', 'b', 'x', 'x', 'c', 'd']));

        self::assertContains(['t3', 't4'], self::unordered($plan->rounds[0]));
        self::assertContains(['t1', 't2'], self::unordered($plan->rounds[4]));
        self::assertNotContains(['t3', 't4'], self::unordered($plan->rounds[4]));
        // With 3–4 excluded, 3 and 4 have to meet 5 and 6: 5–6 cannot be last either.
        self::assertSame([[3, 4], [5, 6]], $plan->unmetSeedPairs);
    }

    #[Test]
    public function closeSeedsTendToPlayLater(): void
    {
        $plan = RoundRobinGenerator::generate(self::teams(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h']));
        $distances = array_map(static fn(array $round): int => array_sum(array_map(
            static fn(array $m): int => (self::seed($m[0]) - self::seed($m[1])) ** 2,
            $round,
        )), $plan->rounds);

        $sorted = $distances;
        rsort($sorted);
        self::assertSame($sorted, $distances, 'seed distance decreases from round to round');
        self::assertSame(4, end($distances), 'last round: 1–2, 3–4, 5–6, 7–8');
    }

    #[Test]
    public function oddTeamCountGivesTheWeakestTeamTheByeInTheLastRound(): void
    {
        $plan = RoundRobinGenerator::generate(self::teams(['a', 'b', 'c', 'd', 'e']));

        self::assertSame('t5', $plan->byes[4]);
        self::assertEqualsCanonicalizing([['t1', 't2'], ['t3', 't4']], self::unordered($plan->rounds[4]));
    }

    /**
     * @param list<string> $clubs club per team, in seed order
     *
     * @return list<ScheduleTeam> "t1", "t2", … with seeds 1, 2, … (shuffled input order)
     */
    private static function teams(array $clubs): array
    {
        $teams = array_map(
            static fn(int $index, string $club): ScheduleTeam => new ScheduleTeam(
                't' . ($index + 1),
                $club,
                $index + 1,
            ),
            array_keys($clubs),
            $clubs,
        );

        return array_reverse($teams);
    }

    /**
     * @param list<array{string, string}> $round
     *
     * @return list<array{string, string}> pairs ordered by seed
     */
    private static function unordered(array $round): array
    {
        return array_map(static fn(array $m): array => (
            self::seed($m[0]) < self::seed($m[1]) ? [$m[0], $m[1]] : [$m[1], $m[0]]
        ), $round);
    }

    private static function seed(string $id): int
    {
        return (int) substr($id, 1);
    }
}
