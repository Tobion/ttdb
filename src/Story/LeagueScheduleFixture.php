<?php

declare(strict_types=1);

namespace App\Story;

use App\Domain\Match\MatchReport;
use App\Domain\Match\MatchReporter;
use App\Domain\Match\MatchScheduler;
use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Entity\TeamMatch;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Matches and results of the development data ({@see AppStory}).
 */
final readonly class LeagueScheduleFixture
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MatchScheduler $scheduler,
        private MatchReporter $reporter,
    ) {}

    /**
     * Double round robin per league group (not the M6 generator, just a simple circle method): first half
     * from mid-August, second half mirrored from January, each match on the home venue's weekday. Matches
     * before 1 October 2027 have results; one with a player who did not appear, one with an unknown player;
     * one match is postponed.
     */
    public function create(): void
    {
        $resultsUntil = new \DateTimeImmutable('2027-10-01');
        $matches = [];

        $groups = $this->entityManager->getRepository(MatchGroup::class)->findBy([], ['name' => 'ASC']);

        foreach ($groups as $group) {
            $teams = $this->entityManager->getRepository(Team::class)->findBy(['group' => $group], ['slug' => 'ASC']);

            foreach (self::roundRobin($teams) as $round => $pairings) {
                foreach ($pairings as [$home, $away]) {
                    $matches[] = $this->scheduleMatch($group, $home, $away, $round, count($teams));
                }
            }
        }

        $this->entityManager->flush();

        foreach ($matches as $index => $match) {
            if (!(null !== $match->scheduledAt && $match->scheduledAt < $resultsUntil)) {
                continue;
            }

            $report = RandomMatchReports::random($match);
            $report = match ($index) {
                0 => RandomMatchReports::withoutPlayerZ($report),
                1 => RandomMatchReports::withUnknownPlayerY($report),
                default => $this->withSubstitute($match, $report),
            };
            $this->reporter->enter($match, $report, null);
        }

        $postponed = end($matches);
        \assert($postponed instanceof TeamMatch, description: 'there are matches');
        $this->scheduler->reschedule($postponed, $postponed->scheduledAt?->modify('+2 days'), $postponed->venue, null);
        $this->entityManager->flush();
    }

    /**
     * @param list<Team> $teams
     *
     * @return list<list<array{Team, Team}>> rounds of the first and (mirrored) second half
     */
    private static function roundRobin(array $teams): array
    {
        $slots = (count($teams) % 2) === 1 ? [...$teams, null] : $teams;
        $count = count($slots);
        $firstHalf = [];

        for ($round = 0; $round < ($count - 1); ++$round) {
            $pairings = [];

            for ($i = 0; $i < intdiv($count, num2: 2); ++$i) {
                [$a, $b] = [$slots[$i], $slots[$count - 1 - $i]];

                if (null !== $a && null !== $b) {
                    $pairings[] = 0 === (($round + $i) % 2) ? [$a, $b] : [$b, $a];
                }
            }

            $firstHalf[] = $pairings;
            // Circle method: the first slot stays, the others rotate.
            $slots = [$slots[0], $slots[$count - 1], ...array_slice($slots, offset: 1, length: $count - 2)];
        }

        $secondHalf = array_map(static fn(array $pairings): array => array_map(static fn(array $pairing): array => [
            $pairing[1],
            $pairing[0],
        ], $pairings), $firstHalf);

        return [...$firstHalf, ...$secondHalf];
    }

    private function scheduleMatch(MatchGroup $group, Team $home, Team $away, int $round, int $teams): TeamMatch
    {
        $league = $group->category->competition;
        $roundsPerHalf = ($teams % 2) === 1 ? $teams : $teams - 1;
        $start = $round < $roundsPerHalf ? $league->firstHalfFrom : $league->secondHalfFrom;
        \assert(null !== $start, description: 'the league has halves');
        $weekStart = $start->modify(sprintf('monday this week +%d weeks', ($round % $roundsPerHalf) * 2));
        $venue = $home->venue;
        $day = null === $venue ? $weekStart : $weekStart->modify(sprintf('+%d days', $venue->weekday->isoNumber() - 1));
        $time = null === $venue ? '20:00' : $venue->defaultStartTime->format('H:i');

        return $this->scheduler->createLeagueMatch($group, $home, $away, $day->modify($time), $venue);
    }

    /**
     * Team 1 of a club sometimes plays with a player of the club's team 2 at C (Ersatzspieler).
     */
    private function withSubstitute(TeamMatch $match, MatchReport $report): MatchReport
    {
        $home = $match->homeTeam;
        $day = (int) $match->scheduledAt?->format('j');

        if (null === $home || 1 !== $home->number || 1 === ($day % 2)) {
            return $report;
        }

        $second = $this->entityManager
            ->getRepository(Team::class)
            ->findOneBy([
                'competition' => $home->competition,
                'club' => $home->club,
                'number' => 2,
            ]);
        $substitute = $second?->players()[0] ?? null;

        if (null === $substitute) {
            return $report;
        }

        return new MatchReport(
            ['C' => $substitute] + $report->lineup,
            $report->doubles,
            $report->games,
            $report->startedAt,
            $report->endedAt,
            $report->remarks,
        );
    }
}
