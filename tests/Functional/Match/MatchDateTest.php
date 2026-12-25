<?php

declare(strict_types=1);

namespace App\Tests\Functional\Match;

use App\Domain\Match\Forfeit;
use App\Domain\Match\MatchScheduler;
use App\Domain\Match\MatchStatus;
use App\Domain\MatchDate\MatchDateAgreement;
use App\Domain\MatchDate\ProposalImpossible;
use App\Entity\AppUser;
use App\Entity\MatchScheduleChange;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use App\Tests\Support\ResultMail;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

/**
 * Cup teams enter the date they agreed on (SPEC §2.4 "Arranging the date").
 */
#[ResetDatabase]
final class MatchDateTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;
    private MatchFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-10-01 12:00');
        $this->client = static::createClient();
        $this->fixture = new MatchFixture(cup: true);
        $this->fixture->match->reschedule(null, null);
        save($this->fixture->match);
    }

    #[Test]
    public function aPlayerEntersTheAgreedDateAndTheOthersAreTold(): void
    {
        $this->client->loginUser($this->player());
        $this->client->request('GET', $this->url());
        self::assertSelectorTextContains('.match-meta', 'Datum noch offen');
        $this->client->enableProfiler();
        $this->client->clickLink('Termin vereinbaren');
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        $this->submit('2027-10-20T19:30');

        self::assertResponseRedirects($this->url());
        $match = refresh($this->fixture->match);
        self::assertSame('2027-10-20 19:30', $match->scheduledAt?->format('Y-m-d H:i'));
        self::assertSame('Halle CupHeim', $match->venue?->name, 'the home venue is preselected');
        self::assertTrue($match->dateAgreed);

        self::assertEmailCount(1);
        $email = ResultMail::assertSentTo(
            [$this->fixture->home[1]->person, $this->fixture->away[0]->person, $this->fixture->away[1]->person],
            'Termin eingetragen: CupHeim 1 – CupGast 1',
            self::getMailerEvent(),
        );

        foreach (['CupHeim1 Spieler', 'Mittwoch, 20.10.2027, 19:30 Uhr', 'Halle CupHeim', $this->url()] as $expected) {
            self::assertEmailTextBodyContains($email, $expected);
            self::assertEmailHtmlBodyContains($email, $expected);
        }

        self::assertEmailTextBodyNotContains($email, 'bisher');

        $this->client->followRedirect();
        self::assertSelectorTextContains('.match-meta', '20.10.2027, 19:30');
        self::assertSelectorTextNotContains('.match-header', 'Verschoben');
    }

    #[Test]
    public function aMatchWithADateIsNotMovedByEnteringAnother(): void
    {
        $this->client->loginUser($this->player());
        $crawler = $this->client->request('GET', $this->url('/dates'));
        $form = $crawler->selectButton('Termin speichern')->form(['match_date[scheduledAt]' => '2027-10-27T19:30']);
        // Meanwhile somebody else entered another date.
        $this->agree('2027-10-20 19:30');
        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[name="match_date"]');
        self::assertSelectorTextContains('h2', 'Verschiebung anfragen');
        self::assertSame('2027-10-20', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d'));
        self::assertEmailCount(0);
    }

    #[Test]
    public function twoTeamsEnteringADateAtTheSameTime(): void
    {
        $this->agree('2027-10-20 19:30');
        $changes = $this->scheduleChanges();
        $agreement = self::getContainer()->get(MatchDateAgreement::class);
        self::assertInstanceOf(MatchDateAgreement::class, $agreement);
        $match = $this->fixture->match;
        $venue = $match->venue;
        $player = $this->player();
        $agreement->enter($match, new \DateTimeImmutable('2027-10-20 19:30'), $venue, $player);
        self::assertEmailCount(0);
        self::assertSame($changes, $this->scheduleChanges(), 'the same date: nothing to do');

        try {
            $agreement->enter($match, new \DateTimeImmutable('2027-10-27 19:30'), $venue, $player);
            self::fail('The date is set already.');
        } catch (ProposalImpossible $exception) {
            self::assertSame('date_set', $exception->reason);
        }
    }

    #[Test]
    public function allActiveVenuesCanBeChosenTheHomeClubsFirst(): void
    {
        $other = ClubFactory::createOne(['shortName' => 'AAA', 'slug' => 'aaa']);
        $neutral = VenueFactory::createOne(['club' => $other, 'name' => 'Neutrale Halle']);
        $closed = VenueFactory::createOne(['club' => $other, 'name' => 'Alte Halle']);
        $closed->activate(false);
        save($closed);

        $this->client->loginUser($this->player());
        $crawler = $this->client->request('GET', $this->url('/dates'));
        self::assertSame(
            ['CupHeim', 'CupGast', 'Weitere Spiellokale'],
            $crawler->filter('select[name="match_date[venue]"] optgroup')->extract(['label']),
        );
        self::assertSelectorTextNotContains('select[name="match_date[venue]"]', 'Alte Halle');

        $this->submit('2027-10-20T19:30', $neutral->id->toRfc4122());
        self::assertResponseRedirects($this->url());
        self::assertSame('Neutrale Halle', refresh($this->fixture->match)->venue?->name);
    }

    #[Test]
    public function clubAdminsOfBothClubsAndTheTkMayEnterIt(): void
    {
        $match = $this->fixture->match;
        $admins = [AppUserFactory::new()->tk()->create()];

        foreach ([$match->homeTeam, $match->awayTeam] as $team) {
            self::assertNotNull($team);
            $admin = AppUserFactory::createOne();
            $admin->makeAdminOf($team->club);
            save($admin);
            $admins[] = $admin;
        }

        foreach ($admins as $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', $this->url('/dates'));
            self::assertResponseIsSuccessful();
        }
    }

    #[Test]
    public function othersCannotEnterADate(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists(sprintf('a[href="%s"]', $this->url('/dates')));

        $this->assertNotAllowed();
    }

    #[Test]
    public function anonymousVisitorsLogInFirst(): void
    {
        $this->client->request('GET', $this->url());
        self::assertSelectorExists(sprintf('a[href="%s"]', $this->url('/dates')));
        self::assertSelectorNotExists('.cup-contacts');

        $this->client->request('GET', $this->url('/dates'));
        self::assertResponseRedirects('/login');
    }

    #[Test]
    public function aDateSetByTheTkIsMovedByRequestToo(): void
    {
        $this->fixture->match->reschedule(new \DateTimeImmutable('2027-10-20 19:30'), null);
        save($this->fixture->match);

        $this->client->loginUser($this->player());
        $this->client->request('GET', $this->url('/dates'));
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[name="match_date_proposal"]');
        self::assertSelectorNotExists('form[name="match_date"]');
    }

    #[Test]
    public function aDateIsNoLongerTheTeamsOnlyWhenTheTkChangesIt(): void
    {
        $this->agree('2027-10-20 19:30');
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[publicNote]' => 'Hallenschlüssel holen']);
        self::assertTrue(refresh($this->fixture->match)->dateAgreed, 'only the note changed');

        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[scheduledAt]' => '2027-10-21T19:30']);
        self::assertFalse(refresh($this->fixture->match)->dateAgreed);
    }

    #[Test]
    public function aPostponedMatchGetsANewDate(): void
    {
        $match = $this->fixture->match;
        $match->reschedule(new \DateTimeImmutable('2027-10-20 19:30'), null);
        $match->postpone();
        save($match);

        $this->client->loginUser($this->player());
        $this->client->request('GET', $this->url('/dates'));
        $this->submit('2027-10-27T19:30');

        self::assertResponseRedirects($this->url());
        self::assertSame(MatchStatus::Scheduled, refresh($match)->status);
    }

    #[Test]
    public function noDateForAMatchWithResultOrAnOverSeason(): void
    {
        $this->client->loginUser($this->player());
        self::mockTime('2028-12-01 12:00');
        $this->assertNotAllowed();

        self::mockTime('2027-10-01 12:00');
        $this->fixture->match = refresh($this->fixture->match);
        $this->fixture->match->forfeit(Forfeit::Away);
        save($this->fixture->match);
        $this->assertNotAllowed();
    }

    #[Test]
    #[DataProvider('invalidDates')]
    public function theDateIsInTheFutureAndWithinTheSeason(string $date, string $error): void
    {
        $this->client->loginUser($this->player());
        $this->client->request('GET', $this->url('/dates'));
        $this->submit($date);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="match_date"]', $error);
        self::assertNull(refresh($this->fixture->match)->scheduledAt);
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidDates(): iterable
    {
        yield 'none' => ['', 'Bitte Datum und Zeit angeben.'];
        yield 'past' => ['2027-09-30T19:30', 'Der Termin muss in der Zukunft liegen.'];
        yield 'after the season' => ['2029-01-10T19:30', 'vor dem Saisonende'];
    }

    #[Test]
    public function loggedInUsersSeeTheContactDataOfBothTeamsWhileTheMatchIsOpen(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', $this->url());

        foreach ([...$this->fixture->home, ...$this->fixture->away] as $player) {
            self::assertSelectorTextContains('.cup-contacts', $player->person->fullName);
            self::assertSelectorTextContains('.cup-contacts', (string) $player->person->email);
        }

        $this->fixture->match->forfeit(Forfeit::Away);
        save($this->fixture->match);
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists('.cup-contacts');
    }

    #[Test]
    public function aChangedPairingDropsOnlyAnAgreedDate(): void
    {
        $match = $this->fixture->match;
        [$home, $away] = [$match->homeTeam, $match->awayTeam];
        $this->agree('2027-10-20 19:30');
        $match->pairCupTeams($away, $home);
        self::assertNull($match->scheduledAt);
        self::assertFalse($match->dateAgreed);

        $match->reschedule(new \DateTimeImmutable('2027-10-20 19:30'), null);
        $match->pairCupTeams($home, $away);
        self::assertNotNull($match->scheduledAt);
    }

    private function assertNotAllowed(): void
    {
        $this->client->request('GET', $this->url('/dates'));
        self::assertResponseRedirects($this->url());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Den Termin eines offenen Spiels können nur');
    }

    private function agree(string $date): void
    {
        $scheduler = self::getContainer()->get(MatchScheduler::class);
        self::assertInstanceOf(MatchScheduler::class, $scheduler);
        $scheduler->agreeDate(
            $this->fixture->match,
            new \DateTimeImmutable($date),
            $this->fixture->match->homeTeam?->venue,
            null,
        );
        save($this->fixture->match);
    }

    private function scheduleChanges(): int
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager->getRepository(MatchScheduleChange::class)->count(['match' => $this->fixture->match]);
    }

    private function player(): AppUser
    {
        return AppUserFactory::createOne(['person' => $this->fixture->home[0]->person]);
    }

    private function submit(string $date, ?string $venue = null): void
    {
        $this->client->submitForm('Termin speichern', [
            'match_date[scheduledAt]' => $date,
            ...(null === $venue ? [] : ['match_date[venue]' => $venue]),
        ]);
    }

    private function url(string $suffix = ''): string
    {
        return sprintf('/match/%s%s', $this->fixture->match->id, $suffix);
    }
}
