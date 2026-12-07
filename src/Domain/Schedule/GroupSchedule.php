<?php

declare(strict_types=1);

namespace App\Domain\Schedule;

use App\Domain\Match\MatchScheduler;
use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\TeamMatchRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The TK's schedule of a league group (SPEC §4 item 4): generates the draft (seeds → pairings → dates),
 * swaps home and away in the draft, publishes it. Until published, the matches are a draft only the TK
 * sees; generating again replaces it.
 */
final readonly class GroupSchedule
{
    public function __construct(
        private GroupSeeding $seeding,
        private MatchScheduler $scheduler,
        private TeamMatchRepository $matches,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * (Re)generates the draft: the seeds are renumbered and keep the classification sums of now. Flushes.
     *
     * @throws ScheduleImpossible
     */
    public function generate(MatchGroup $group): RoundRobinPlan
    {
        $this->assertDraft($group);
        $halves = self::halves($group);
        $teams = $this->seeding->renumber($group);

        if (count($teams) < 2) {
            throw new ScheduleImpossible('too_few_teams', 'A group needs at least two teams.');
        }

        foreach ($this->matches->findBy(['group' => $group]) as $match) {
            $this->entityManager->remove($match);
        }

        $this->entityManager->flush();
        $byId = [];

        foreach ($teams as $team) {
            $byId[$team->id->toRfc4122()] = $team;
        }

        $plan = RoundRobinGenerator::generate(array_map(
            static fn(Team $team): ScheduleTeam => new ScheduleTeam(
                $team->id->toRfc4122(),
                $team->club->id->toRfc4122(),
                (int) $team->seed,
            ),
            $teams,
        ));
        $occupancy = $this->matches->venueOccupancy($group);
        $both = $plan->bothHalves();
        $perHalf = count($plan->rounds);
        // Rounds numbered 1…, the Rückrunde continuing the count.
        $rounds = array_combine(range(1, count($both)), $both);
        $this->createHalf(
            $group,
            array_slice($rounds, offset: 0, length: $perHalf, preserve_keys: true),
            $byId,
            $halves[0],
            $occupancy,
        );
        $this->createHalf($group, array_slice($rounds, $perHalf, preserve_keys: true), $byId, $halves[1], $occupancy);
        $this->entityManager->flush();

        return $plan;
    }

    /**
     * Vorrunde and Rückrunde of the group's league with the season's blocked dates.
     *
     * @return array{SchedulePeriod, SchedulePeriod}
     *
     * @throws ScheduleImpossible
     */
    public static function halves(MatchGroup $group): array
    {
        $competition = $group->category->competition;
        $blocked = $competition->season->blockedDates->getValues();

        if (
            null === $competition->firstHalfFrom
            || null === $competition->firstHalfTo
            || null === $competition->secondHalfFrom
            || null === $competition->secondHalfTo
        ) {
            throw new ScheduleImpossible('no_halves', 'The league has no Vorrunde/Rückrunde periods.');
        }

        return [
            new SchedulePeriod($competition->firstHalfFrom, $competition->firstHalfTo, $blocked),
            new SchedulePeriod($competition->secondHalfFrom, $competition->secondHalfTo, $blocked),
        ];
    }

    /**
     * @param array<int, list<array{string, string}>> $rounds by round number: [home id, away id] per match
     * @param array<string, Team> $teams by id
     */
    private function createHalf(
        MatchGroup $group,
        array $rounds,
        array $teams,
        SchedulePeriod $period,
        VenueOccupancy $occupancy,
    ): void {
        $pairs = array_map(static fn(array $matches): array => array_map(static fn(array $match): array => [
            'home' => $teams[$match[0]],
            'away' => $teams[$match[1]],
            'venue' => $teams[$match[0]]->venue,
        ], $matches), array_values($rounds));
        $dates = DateProposer::propose(
            array_map(static fn(array $matches): array => array_column($matches, 'venue'), $pairs),
            $period,
            $occupancy,
        );
        $numbers = array_keys($rounds);

        foreach ($pairs as $index => $matches) {
            foreach ($matches as $number => $match) {
                $this->scheduler
                    ->createLeagueMatch(
                        $group,
                        $match['home'],
                        $match['away'],
                        $dates[$index][$number],
                        $match['venue'],
                    )
                    ->placeInRound($numbers[$index]);
            }
        }
    }

    /**
     * Draft: the away team plays at home instead, on its venue's evening in the same week.
     *
     * @throws ScheduleImpossible
     */
    public function swapHomeAndAway(TeamMatch $match): void
    {
        $group = $match->group ?? throw new ScheduleImpossible('not_league', 'Not a league match.');
        $this->assertDraft($group);
        $venue = $match->awayTeam?->venue;
        $match->swapHomeAndAway(
            $venue,
            null === $venue || null === $match->scheduledAt
                ? $match->scheduledAt
                : DateProposer::eveningInWeek($venue, $match->scheduledAt),
        );
    }

    /**
     * @throws ScheduleImpossible
     */
    public function publish(MatchGroup $group): void
    {
        if ([] === $this->matches->findBy(['group' => $group])) {
            throw new ScheduleImpossible('nothing_to_publish', 'There is no schedule to publish.');
        }

        $group->publishSchedule($this->clock->now());
    }

    private function assertDraft(MatchGroup $group): void
    {
        if ($group->isSchedulePublished()) {
            throw new ScheduleImpossible('published', 'The schedule is published.');
        }
    }
}
