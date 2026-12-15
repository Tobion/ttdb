<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain\Reminder;

use App\Domain\Match\Forfeit;
use App\Domain\Match\GameResult;
use App\Domain\Match\MatchScheduler;
use App\Domain\Match\Side;
use App\Domain\Reminder\OverdueResults;
use App\Domain\Reminder\ResultReminder;
use App\Domain\Tournament\CategoryAssignment;
use App\Entity\MatchScoresheet;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Factory\PersonFactory;
use App\Factory\SeasonFactory;
use App\Tests\Functional\Match\MatchFixture;
use App\Tests\Support\TournamentFixture;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

/**
 * Result reminders (SPEC §2.2): two days after the date of a league or cup match or tournament group of a current
 * season with nothing entered, once, to the home team's captain (else its players) or the group leader.
 */
#[ResetDatabase]
final class ResultReminderTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use MailerAssertionsTrait;

    #[Test]
    public function remindsTheHomePlayersTwoDaysAfterTheMatchOnce(): void
    {
        $fixture = new MatchFixture(); // 2027-09-07 20:00, no captain

        self::mockTime('2027-09-08 09:00');
        self::assertSame([], $this->reminder()->send(), 'one day after: not yet');

        self::mockTime('2027-09-09 09:00');
        $sent = $this->reminder()->send();

        self::assertCount(1, $sent);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(
            ['Heim1 Spieler', 'Heim2 Spieler', 'Heim3 Spieler'],
            array_map(static fn(Address $address): string => $address->getName(), $email->getTo()),
        );
        self::assertEmailHeaderSame($email, 'Subject', 'Resultat fehlt: Heim 1 – Gast 1 vom 07.09.2027');
        self::assertEmailTextBodyContains($email, 'Hallo zusammen');
        self::assertEmailTextBodyContains($email, '/match/' . $fixture->match->id->toRfc4122() . '/edit');
        self::assertEquals(new \DateTimeImmutable('2027-09-09 09:00'), $fixture->match->reminderSentAt);

        self::assertSame([], $this->reminder()->send(), 'only once');
        self::assertEmailCount(1);
    }

    #[Test]
    public function remindsOnlyTheCaptainIfTheTeamHasOne(): void
    {
        $fixture = new MatchFixture();
        $home = $fixture->match->homeTeam;
        self::assertNotNull($home);
        $captain = PersonFactory::createOne(['firstName' => 'Carla', 'lastName' => 'Captain']);
        $home->changeContact($captain, $home->venue);
        save($home);

        self::mockTime('2027-09-09 09:00');
        $this->reminder()->send();

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(
            [(string) $captain->email],
            array_map(static fn(Address $address): string => $address->getAddress(), $email->getTo()),
        );
        self::assertEmailTextBodyContains($email, 'Hallo Carla');
    }

    #[Test]
    public function remindsBothPlayersOfACupHomeTeam(): void
    {
        new MatchFixture(cup: true);

        self::mockTime('2027-09-09 09:00');
        $this->reminder()->send();

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertCount(2, $email->getTo());
    }

    #[Test]
    public function catchesUpMissedDaysButNeverRemindsOlderMatches(): void
    {
        new MatchFixture();

        self::mockTime('2027-09-12 09:00');
        self::assertSame([], $this->reminder()->send(), 'five days after: too old');

        self::mockTime('2027-09-11 09:00');
        self::assertCount(1, $this->reminder()->send(), 'four days after: caught up');
    }

    #[Test]
    public function doesNotRemindWhenTheResultIsEntered(): void
    {
        $fixture = new MatchFixture();
        $fixture->match->forfeit(Forfeit::Away);
        save($fixture->match);

        self::mockTime('2027-09-09 09:00');

        self::assertSame([], $this->reminder()->send());
        self::assertEmailCount(0);
    }

    #[Test]
    public function doesNotRemindWhenAScoresheetPhotoIsUploaded(): void
    {
        $fixture = new MatchFixture();
        save(new MatchScoresheet($fixture->match, 'sheet.jpg', null, new \DateTimeImmutable('2027-09-07 23:00')));

        self::mockTime('2027-09-09 09:00');

        self::assertSame([], $this->reminder()->send());
    }

    #[Test]
    public function doesNotRemindMatchesOfOtherSeasons(): void
    {
        new MatchFixture(season: SeasonFactory::new()->forYear(2027)->create());

        self::mockTime('2027-09-09 09:00');

        self::assertSame([], $this->reminder()->send());
    }

    #[Test]
    public function aNewDateAllowsANewReminder(): void
    {
        $fixture = new MatchFixture();
        self::mockTime('2027-09-09 09:00');
        $this->reminder()->send();

        $this->service(MatchScheduler::class)->reschedule(
            $fixture->match,
            new \DateTimeImmutable('2027-09-14 20:00'),
            $fixture->match->venue,
            null,
        );
        $this->service(EntityManagerInterface::class)->flush();
        self::assertNull($fixture->match->reminderSentAt);

        self::mockTime('2027-09-16 09:00');
        self::assertCount(1, $this->reminder()->send());
        self::assertEmailCount(2);
    }

    #[Test]
    public function aDryRunSendsAndMarksNothing(): void
    {
        $fixture = new MatchFixture();
        self::mockTime('2027-09-09 09:00');

        self::assertCount(1, $this->reminder()->due());

        self::assertEmailCount(0);
        self::assertNull($fixture->match->reminderSentAt);
    }

    #[Test]
    public function remindsTheLeaderOfATournamentGroupWithoutResults(): void
    {
        $group = $this->tournamentGroup();

        self::mockTime('2027-09-23 09:00');
        $this->reminder()->send();

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(
            ['1 Alpha'],
            array_map(static fn(Address $address): string => $address->getName(), $email->getTo()),
        );
        self::assertEmailHeaderSame($email, 'Subject', 'Resultate fehlen: Kategorie 1, Gruppe A vom 21.09.2027');
        self::assertEmailTextBodyContains($email, '/tournament-group/' . $group->id->toRfc4122() . '/edit');
    }

    #[Test]
    public function doesNotRemindATournamentGroupWithAResult(): void
    {
        $group = $this->tournamentGroup();
        $group->recordGame(1, 1, 2, GameResult::walkover(Side::Home, 3));
        save($group);

        self::mockTime('2027-09-23 09:00');

        self::assertSame([], $this->reminder()->send());
    }

    #[Test]
    public function overdueResultsAreListedAfter48HoursWithTheirReminderStatus(): void
    {
        $group = $this->tournamentGroup();
        $fixture = new MatchFixture(season: $group->round->competition->season);

        self::mockTime('2027-09-09 19:00');
        self::assertSame([], $this->service(OverdueResults::class)->all(), 'within 48 hours');

        self::mockTime('2027-09-23 21:00');
        $overdue = $this->service(OverdueResults::class)->all();

        self::assertSame(
            ['Heim 1 – Gast 1', 'Kategorie 1, Gruppe A'],
            array_map(static fn($result): string => $result->title, $overdue),
        );
        self::assertNull($overdue[0]->remindedAt);
        self::assertCount(3, $overdue[0]->recipients);

        $fixture->match->markReminded(new \DateTimeImmutable('2027-09-09 09:00'));
        save($fixture->match);
        self::assertNotNull($this->service(OverdueResults::class)->all()[0]->remindedAt);
    }

    /**
     * Group A of category 1 in the first round (2027-09-21 19:00) with three players, "1 Alpha" leads it.
     */
    private function tournamentGroup(): TournamentGroup
    {
        $fixture = new TournamentFixture(['Alpha' => [9, 8, 7]]);
        $category = $fixture->categories[1];
        $group = new TournamentGroup($fixture->rounds[1], $category, 'Gruppe A');
        $leader = null;

        foreach (['Alpha 1', 'Alpha 2', 'Alpha 3'] as $name) {
            $entry = new TournamentEntry(
                $fixture->tournament,
                $fixture->players[$name],
                $fixture->season->startsOn,
                null,
            );
            $entry->assignCategory($category, CategoryAssignment::Automatic);
            save($entry);
            $group->add($entry);
            $leader ??= $entry;
        }

        $group->schedule(new \DateTimeImmutable('2027-09-21 19:00'), null, $leader);
        $group->publish(new \DateTimeImmutable('2027-09-01'));

        return save($group);
    }

    private function reminder(): ResultReminder
    {
        return $this->service(ResultReminder::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
