<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Schedule;

use App\Domain\Schedule\DateProposer;
use App\Domain\Schedule\SchedulePeriod;
use App\Domain\Schedule\VenueOccupancy;
use App\Domain\Venue\Weekday;
use App\Entity\BlockedDate;
use App\Entity\Club;
use App\Entity\Region;
use App\Entity\Season;
use App\Entity\Venue;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DateProposerTest extends TestCase
{
    private Venue $tuesday;
    private Season $season;

    #[\Override]
    protected function setUp(): void
    {
        $this->tuesday = new Venue(
            new Club(self::region(), 'TTC Muster', 'Muster', 'muster'),
            'Halle',
            'halle',
            Weekday::Tuesday,
            new \DateTimeImmutable('20:00'),
        );
        $this->season = new Season(
            self::region(),
            2027,
            new \DateTimeImmutable('2027-08-01'),
            new \DateTimeImmutable('2028-05-31'),
        );
    }

    #[Test]
    public function spreadsTheRoundsFromTheFirstToTheLastWeekOnTheVenuesEvening(): void
    {
        $occupancy = new VenueOccupancy();

        $dates = self::days(DateProposer::propose(
            $this->rounds(4),
            new SchedulePeriod(new \DateTimeImmutable('2027-08-16'), new \DateTimeImmutable('2027-12-18'), []),
            $occupancy,
        ));

        // 18 weeks (16 Aug – 18 Dec): rounds in weeks 0, 5, 11, 17
        self::assertSame(['2027-08-17 20:00', '2027-09-21 20:00', '2027-11-02 20:00', '2027-12-14 20:00'], $dates);
    }

    #[Test]
    public function blockedEveningMovesTheMatchToTheNextWeek(): void
    {
        $occupancy = new VenueOccupancy();
        $blocked = [new BlockedDate(
            $this->season,
            new \DateTimeImmutable('2027-08-16'),
            new \DateTimeImmutable('2027-08-22'),
            'Ferien',
        )];

        $dates = self::days(DateProposer::propose(
            $this->rounds(1),
            new SchedulePeriod(new \DateTimeImmutable('2027-08-16'), new \DateTimeImmutable('2027-12-18'), $blocked),
            $occupancy,
        ));

        self::assertSame(['2027-08-24 20:00'], $dates);
    }

    #[Test]
    public function fullVenueMovesTheMatchToTheNextWeekAndCountsTheProposals(): void
    {
        $occupancy = new VenueOccupancy();
        $occupancy->add($this->tuesday, new \DateTimeImmutable('2027-08-17'));

        $dates = self::days(DateProposer::propose(
            [[$this->tuesday, $this->tuesday]],
            new SchedulePeriod(new \DateTimeImmutable('2027-08-16'), new \DateTimeImmutable('2027-12-18'), []),
            $occupancy,
        ));

        // The first evening is taken by another match; both matches of the round can't share the next one.
        self::assertSame(['2027-08-24 20:00', '2027-08-31 20:00'], $dates);
        self::assertSame(1, $occupancy->count($this->tuesday, new \DateTimeImmutable('2027-08-24')));
    }

    #[Test]
    public function venueWithTwoParallelMatchesTakesBoth(): void
    {
        $this->tuesday->changeMaxParallelMatches(2);
        $occupancy = new VenueOccupancy();

        $dates = self::days(DateProposer::propose(
            [[$this->tuesday, $this->tuesday]],
            new SchedulePeriod(new \DateTimeImmutable('2027-08-16'), new \DateTimeImmutable('2027-12-18'), []),
            $occupancy,
        ));

        self::assertSame(['2027-08-17 20:00', '2027-08-17 20:00'], $dates);
    }

    #[Test]
    public function keepsTheRoundsEveningWhenNothingFitsAndHasNoDateWithoutVenue(): void
    {
        $occupancy = new VenueOccupancy();
        $blocked = [new BlockedDate(
            $this->season,
            new \DateTimeImmutable('2027-12-01'),
            new \DateTimeImmutable('2027-12-31'),
            'Ferien',
        )];

        $dates = DateProposer::propose(
            [[$this->tuesday, null]],
            new SchedulePeriod(new \DateTimeImmutable('2027-12-13'), new \DateTimeImmutable('2027-12-18'), $blocked),
            $occupancy,
        );

        self::assertSame('2027-12-14 20:00', $dates[0][0]?->format('Y-m-d H:i'), 'conflict shown in the preview');
        self::assertNull($dates[0][1]);
    }

    /**
     * @param positive-int $count
     *
     * @return list<list<?Venue>>
     */
    private function rounds(int $count): array
    {
        return array_fill(0, $count, [$this->tuesday]);
    }

    /**
     * @param list<list<?\DateTimeImmutable>> $dates
     *
     * @return list<?string>
     */
    private static function days(array $dates): array
    {
        return array_map(static fn(?\DateTimeImmutable $date): ?string => $date?->format(
            'Y-m-d H:i',
        ), array_merge(...$dates));
    }

    private static function region(): Region
    {
        return new Region('SFFS Tischtennis Region Zürich', 'Zürich', 'zh');
    }
}
