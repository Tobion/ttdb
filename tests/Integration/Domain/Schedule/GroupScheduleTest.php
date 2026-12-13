<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain\Schedule;

use App\Domain\Schedule\GroupSchedule;
use App\Domain\Schedule\GroupSeeding;
use App\Domain\Schedule\ScheduleConflict;
use App\Domain\Schedule\ScheduleImpossible;
use App\Domain\Schedule\ScheduleReview;
use App\Domain\Venue\Weekday;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\TeamMatchRepository;
use App\Tests\Support\LeagueGroupFixture;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class GroupScheduleTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private LeagueGroupFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        // Seeds by points: muster-1 (30) 1, basel-1 (25) 2, muster-2 (20) 3, chur-1 (10) 4
        $this->fixture = new LeagueGroupFixture([
            'muster-1' => ['Muster', 30, Weekday::Tuesday],
            'muster-2' => ['Muster', 20, Weekday::Tuesday],
            'basel-1' => ['Basel', 25, Weekday::Wednesday],
            'chur-1' => ['Chur', 10, Weekday::Thursday],
        ]);
    }

    #[Test]
    public function generatesTheDraftWithClubMatchFirstAndDecisiveMatchesLast(): void
    {
        $this->generate();

        self::assertSame([1 => 'muster-1', 'basel-1', 'muster-2', 'chur-1'], $this->bySeed());
        self::assertSame(30, $this->fixture->teams['muster-1']->seedPoints);

        $rounds = $this->rounds();
        self::assertSame([1, 2, 3, 4, 5, 6], array_keys($rounds));
        self::assertContains(['muster-1', 'muster-2'], $rounds[1], 'same club first');
        self::assertEqualsCanonicalizing(
            [
                ['muster-1', 'basel-1'],
                ['muster-2', 'chur-1'],
            ],
            $rounds[3],
            'decisive last',
        );
        self::assertContains(['muster-1', 'muster-2'], $rounds[4], 'Rückrunde in the same order');
        self::assertEqualsCanonicalizing(
            [
                ['muster-1', 'basel-1'],
                ['muster-2', 'chur-1'],
            ],
            $rounds[6],
        );

        foreach ($this->groupMatches() as $match) {
            $date = $match->scheduledAt;
            self::assertNotNull($date);
            self::assertSame(
                $match->homeTeam?->venue?->weekday->isoNumber(),
                (int) $date->format('N'),
                'home venue weekday',
            );
            self::assertSame($match->homeTeam?->venue, $match->venue);
            self::assertFalse($match->isPublic(), 'draft');
            [$from, $to] = ($match->scheduleRound ?? 0) <= 3
                ? ['2027-08-16', '2027-12-18']
                : ['2028-01-10', '2028-05-20'];
            self::assertGreaterThanOrEqual($from, $date->format('Y-m-d'));
            self::assertLessThanOrEqual($to, $date->format('Y-m-d'));
        }

        $review = $this->service(ScheduleReview::class)->review($this->fixture->group);
        self::assertSame([], $review['clubPairsLate']);
        self::assertSame([], $review['seedPairsNotLast']);
        self::assertSame(3, $review['firstHalfRounds']);
    }

    #[Test]
    public function reviewIsBasedOnTheGeneratedScheduleWhenATeamWithdrawsAfterwards(): void
    {
        $this->generate();
        $this->fixture->teams['basel-1']->withdraw(new \DateTimeImmutable('2027-09-01'));
        $this->service(EntityManagerInterface::class)->flush();

        $review = $this->service(ScheduleReview::class)->review($this->fixture->group);

        self::assertSame(3, $review['firstHalfRounds'], 'still 4 teams generated');
        self::assertSame([], $review['seedPairsNotLast'], 'seed 2 keeps its place in the pairs 1–2, 3–4');
        self::assertSame([], $review['clubPairsLate']);
    }

    #[Test]
    public function homeAndAwayAreSwappedInTheRueckrunde(): void
    {
        $this->generate();
        $rounds = $this->rounds(oriented: true);

        foreach ([1, 2, 3] as $round) {
            self::assertEqualsCanonicalizing(
                array_map(static fn(array $pair): array => [$pair[1], $pair[0]], $rounds[$round]),
                $rounds[$round + 3],
            );
        }
    }

    #[Test]
    public function regeneratingReplacesTheDraftAndPublishedSchedulesAreFixed(): void
    {
        $this->generate();
        $this->generate();
        self::assertCount(12, $this->groupMatches());

        $this->service(GroupSchedule::class)->publish($this->fixture->group);
        $this->service(EntityManagerInterface::class)->flush();
        self::assertTrue($this->groupMatches()[0]->isPublic());

        $this->expectException(ScheduleImpossible::class);
        $this->generate();
    }

    #[Test]
    public function swappingMovesTheMatchToTheNewHomeVenuesEveningOfTheWeek(): void
    {
        $this->generate();
        $match = array_values(array_filter(
            $this->groupMatches(),
            fn(TeamMatch $match): bool => 'chur-1' === $this->key($match->awayTeam),
        ))[0];
        $week = $match->scheduledAt?->modify('monday this week')->format('Y-m-d');

        $this->service(GroupSchedule::class)->swapHomeAndAway($match);

        self::assertSame('chur-1', $this->key($match->homeTeam));
        self::assertSame($this->fixture->teams['chur-1']->venue, $match->venue);
        self::assertSame('4', $match->scheduledAt?->format('N'), 'Thursday');
        self::assertSame($week, $match->scheduledAt?->modify('monday this week')->format('Y-m-d'));
    }

    #[Test]
    public function reviewShowsConflictsAndUnmetWishesOfManualChanges(): void
    {
        $this->fixture->season->addBlockedDate(
            new \DateTimeImmutable('2027-10-04'),
            new \DateTimeImmutable('2027-10-10'),
            'Herbstferien',
        );
        $this->generate();
        $matches = $this->groupMatches();
        $first = $matches[0];
        // Moved into the holidays and next to another match of the same team.
        $first->reschedule(new \DateTimeImmutable('2027-10-05 20:00'), $first->venue);
        $other = array_values(array_filter(
            $matches,
            static fn(TeamMatch $match): bool => $match !== $first
            && in_array($first->homeTeam, [$match->homeTeam, $match->awayTeam], strict: true),
        ))[0];
        $other->reschedule(new \DateTimeImmutable('2027-10-08 20:00'), $other->venue);
        $this->service(EntityManagerInterface::class)->flush();

        $conflicts = $this->service(ScheduleReview::class)->review($this->fixture->group)['conflicts'];

        self::assertContains(ScheduleConflict::Blocked, $conflicts[$first->id->toRfc4122()]);
        self::assertContains(ScheduleConflict::ShortRest, $conflicts[$first->id->toRfc4122()]);
        self::assertContains(ScheduleConflict::ShortRest, $conflicts[$other->id->toRfc4122()]);
    }

    private function generate(): void
    {
        $this->service(GroupSeeding::class)->seedByPoints($this->fixture->group);
        $this->service(EntityManagerInterface::class)->flush();
        $this->service(GroupSchedule::class)->generate($this->fixture->group);
    }

    /**
     * @return array<int, list<array{string, string}>> round => team keys per match (by seed, or home first)
     */
    private function rounds(bool $oriented = false): array
    {
        $rounds = [];

        foreach ($this->groupMatches() as $match) {
            $home = $this->key($match->homeTeam);
            $away = $this->key($match->awayTeam);
            $pair = $oriented || ($match->homeTeam->seed ?? 0) < ($match->awayTeam->seed ?? 0)
                ? [$home, $away]
                : [$away, $home];
            $rounds[(int) $match->scheduleRound][] = $pair;
        }

        ksort($rounds);

        return $rounds;
    }

    /**
     * @return list<TeamMatch>
     */
    private function groupMatches(): array
    {
        return $this->service(TeamMatchRepository::class)->findBy(['group' => $this->fixture->group], [
            'scheduleRound' => 'ASC',
            'scheduledAt' => 'ASC',
        ]);
    }

    /**
     * @return array<int, string> seed => team key
     */
    private function bySeed(): array
    {
        $seeds = [];

        foreach ($this->fixture->teams as $key => $team) {
            $seeds[(int) $team->seed] = $key;
        }

        ksort($seeds);

        return $seeds;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    /**
     * The fixture's key of the team ("chur-1").
     */
    private function key(?Team $team): string
    {
        return (string) array_search($team, $this->fixture->teams, strict: true);
    }
}
