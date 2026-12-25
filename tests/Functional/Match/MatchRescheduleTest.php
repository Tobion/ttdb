<?php

declare(strict_types=1);

namespace App\Tests\Functional\Match;

use App\Domain\Match\Forfeit;
use App\Domain\MatchDate\ProposalStatus;
use App\Entity\AppUser;
use App\Entity\MatchDateProposal;
use App\Entity\MatchScheduleChange;
use App\Entity\Person;
use App\Entity\Team;
use App\Factory\AppUserFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PersonFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use App\Tests\Support\ResultMail;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mailer\Event\MessageEvent;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;
use function Zenstruck\Foundry\Persistence\save;

/**
 * The teams move a match with a date by a reschedule request (SPEC §2.2.5); the cup works the same way.
 */
#[ResetDatabase]
final class MatchRescheduleTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;
    private MatchFixture $fixture;
    private AppUser $homeCaptain;
    private AppUser $awayCaptain;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-09-01 12:00');
        $this->client = static::createClient();
        // On 07.09.2027 20:00
        $this->fixture = new MatchFixture();
        $this->homeCaptain = self::captain($this->fixture->match->homeTeam);
        $this->awayCaptain = self::captain($this->fixture->match->awayTeam);
    }

    #[Test]
    public function aCaptainAsksForAnotherDateAndTheOtherAccepts(): void
    {
        $tk = AppUserFactory::new()->tk()->create();
        $this->client->loginUser($this->homeCaptain);
        $this->client->request('GET', $this->url());
        $this->client->enableProfiler();
        $this->client->clickLink('Verschiebung anfragen');
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorNotExists('form[name="match_date"]', 'no direct entry with a date');
        self::assertSelectorExists('main a[href="/contact"]');
        $this->client->submitForm('Anfrage senden', [
            'match_date_proposal[dates][0][date]' => '2027-10-20',
            'match_date_proposal[dates][0][time]' => '19:30',
            'match_date_proposal[note]' => 'Ferien',
        ]);
        self::assertResponseRedirects($this->url('/dates'));

        $request = ResultMail::assertSentTo(
            [$this->awayCaptain->person],
            'Verschiebungsanfrage: Heim 1 – Gast 1',
            self::lastMail(),
        );
        $text = 'möchte euer Spiel verschieben und schlägt einen Termin vor:';
        self::assertEmailTextBodyContains($request, $text);
        self::assertEmailHtmlBodyContains($request, $text);
        self::assertEmailTextBodyContains($request, 'gilt der bisherige: 07.09.2027 20:00 Uhr');
        self::assertSame('2027-09-07', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d'), 'stands');

        $this->client->loginUser($this->awayCaptain);
        $this->client->enableProfiler();
        $this->client->request('GET', $this->url());
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('.notes', 'Heim 1 möchte das Spiel verschieben und schlägt einen Termin vor.');
        $this->client->clickLink('Verschiebungsanfrage ansehen');
        self::assertSelectorTextContains('.date-proposal h3', 'Verschiebungsanfrage von Heim 1');
        self::assertSelectorTextContains('.date-proposal', 'Bis zu einer Einigung gilt der bisherige Termin.');
        $this->client->submitForm('Annehmen');

        self::assertSame('2027-10-20 19:30', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d H:i'));
        self::assertEmailCount(3, message: 'the request, then the new date to the teams and the TK');
        $agreed = ResultMail::assertSentTo(
            [$this->homeCaptain->person],
            'Spiel verschoben: Heim 1 – Gast 1',
            self::getMailerEvent(1),
        );
        self::assertEmailTextBodyContains($agreed, 'einen vorgeschlagenen Termin für euer Spiel angenommen');
        self::assertEmailTextBodyContains($agreed, 'bisher 07.09.2027 20:00 Uhr');

        $event = self::getMailerEvent(2);
        self::assertSame([$tk->email], self::recipients($event));
        $report = self::getMailerMessage(2);
        self::assertNotNull($report);
        self::assertEmailSubjectContains($report, 'Spiel verschoben: Heim 1 – Gast 1');

        foreach ([
            'Gruppe A1',
            'Mittwoch, 20.10.2027, 19:30 Uhr',
            'bisher 07.09.2027 20:00 Uhr',
            'Halle Heim',
            'Angenommen von ' . $this->awayCaptain->person->fullName,
            $this->url(),
        ] as $expected) {
            self::assertEmailTextBodyContains($report, $expected);
            self::assertEmailHtmlBodyContains($report, $expected);
        }

        self::assertEmailHtmlBodyNotContains($report, 'Kontaktangaben der TK');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.match-header', 'Verschoben vom 07.09.2027 20:00');
        self::assertSame(1, repository(MatchScheduleChange::class)->count(['match' => $this->fixture->match->id]));
    }

    #[Test]
    public function theContactDataOfBothCaptainsIsOnThePageForTheDates(): void
    {
        $this->homeCaptain->person->changeContact('captain@example.com', '079 123 45 67');
        save($this->homeCaptain->person);
        $this->client->loginUser($this->awayCaptain);
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists('.match-contacts');

        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/dates'));
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorCount(2, '.match-contacts article', 'the captains, not the players');
        self::assertSelectorTextContains('.match-contacts', $this->homeCaptain->person->fullName);
        self::assertSelectorTextContains('.match-contacts', 'Captain Heim 1');
        self::assertSelectorExists('.match-contacts a[href="mailto:captain@example.com"]');
        self::assertSelectorExists('.match-contacts a[href="tel:0791234567"]');
        self::assertSelectorTextContains('.match-contacts', $this->awayCaptain->person->fullName);

        // Without a captain the players' data stays hidden.
        foreach ([$this->fixture->match->homeTeam, $this->fixture->match->awayTeam] as $team) {
            self::assertNotNull($team);
            $current = refresh($team);
            $current->changeContact(null, $current->venue);
            save($current);
        }

        $this->client->loginUser(AppUserFactory::createOne(['person' => $this->fixture->home[0]->person]));
        $this->client->request('GET', $this->url('/dates'));
        self::assertSelectorExists('form[name="match_date_proposal"]');
        self::assertSelectorNotExists('.match-contacts');
    }

    #[Test]
    public function aDeclinedOrWithdrawnRequestKeepsTheDate(): void
    {
        AppUserFactory::new()->tk()->create();
        $this->request('2027-10-20');
        $this->client->loginUser($this->awayCaptain);
        $this->client->request('GET', $this->url('/dates'));
        $this->client->submitForm('Vorschlag ablehnen');
        ResultMail::assertSentTo(
            [$this->homeCaptain->person],
            'Verschiebung abgelehnt: Heim 1 – Gast 1',
            self::lastMail(),
        );

        $this->request('2027-10-21');
        $this->client->request('GET', $this->url('/dates'));
        $this->client->submitForm('Vorschlag zurückziehen');
        ResultMail::assertSentTo(
            [$this->awayCaptain->person],
            'Verschiebungsanfrage zurückgezogen: Heim 1 – Gast 1',
            self::lastMail(),
        );

        self::assertSame('2027-09-07', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d'));
        self::assertEmailCount(4, message: 'none to the TK');
    }

    #[Test]
    public function theTkIsNotToldOfItsOwnChanges(): void
    {
        // Player of the away team and member of the TK
        $player = AppUserFactory::new()->tk()->create(['person' => $this->fixture->away[0]->person]);
        $this->request('2027-10-20');
        $this->client->loginUser($player);
        $this->client->request('GET', $this->url('/dates'));
        $this->client->submitForm('Annehmen');
        self::assertEmailCount(2, message: 'request and new date, no other TK member to tell');

        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[scheduledAt]' => '2027-11-03T19:30']);
        self::assertSame('2027-11-03', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d'));
        self::assertEmailCount(2);
    }

    #[Test]
    public function theTkChangesTheDateItselfAndEndsTheRequest(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists(sprintf('a[href="%s"]', $this->url('/dates')), 'nothing to do there for the TK');

        $this->request('2027-10-20');
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/dates'));
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorExists('.date-proposal');
        self::assertSelectorNotExists('.date-proposal form');
        $this->client->clickLink('Als TK den Termin direkt ändern');
        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[scheduledAt]' => '2027-11-03T19:30']);
        self::assertResponseRedirects();
        self::assertSame('2027-11-03', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d'));

        $request = repository(MatchDateProposal::class)->findOneBy(['match' => $this->fixture->match->id]);
        self::assertInstanceOf(MatchDateProposal::class, $request);
        self::assertSame(ProposalStatus::Ended, refresh($request)->status);
    }

    #[Test]
    public function aResultEndsTheRequest(): void
    {
        $this->request('2027-10-20');
        $match = refresh($this->fixture->match);
        $match->forfeit(Forfeit::Away);
        save($match);

        $request = repository(MatchDateProposal::class)->findOneBy(['match' => $match->id]);
        self::assertInstanceOf(MatchDateProposal::class, $request);
        self::assertSame(ProposalStatus::Ended, refresh($request)->status);
    }

    #[Test]
    public function playersAndClubAdminsAskTooOthersDoNot(): void
    {
        $admin = AppUserFactory::createOne();
        $team = $this->fixture->match->awayTeam;
        self::assertNotNull($team);
        $admin->makeAdminOf($team->club);
        save($admin);

        foreach ([AppUserFactory::createOne(['person' => $this->fixture->home[2]->person]), $admin] as $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', $this->url('/dates'));
            self::assertSelectorExists('form[name="match_date_proposal"]');
        }

        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists(sprintf('a[href="%s"]', $this->url('/dates')));
        $this->client->request('GET', $this->url('/dates'));
        self::assertResponseRedirects($this->url());
    }

    #[Test]
    public function aMatchThatDidNotTakePlaceCanStillBeMoved(): void
    {
        self::mockTime('2027-09-09 12:00');
        $this->request('2027-10-20');
        $this->client->loginUser($this->awayCaptain);
        $this->client->request('GET', $this->url('/dates'));
        $this->client->submitForm('Annehmen');

        self::assertSame('2027-10-20', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d'));
    }

    #[Test]
    public function aPostponedMatchHasNoDateAnyMore(): void
    {
        $tk = AppUserFactory::new()->tk()->create();
        $match = $this->fixture->match;
        $match->postpone();
        save($match);
        $this->client->loginUser($this->homeCaptain);
        $this->client->request('GET', $this->url());
        $this->client->clickLink('Termin vereinbaren');
        self::assertInputValueSame('match_date[scheduledAt]', '');
        $this->client->submitForm('Termin speichern', ['match_date[scheduledAt]' => '2027-10-20T19:30']);

        self::assertSame('2027-10-20', refresh($match)->scheduledAt?->format('Y-m-d'));
        self::assertEmailCount(2, message: 'the other captain and the TK');
        self::assertSame([$tk->email], self::recipients(self::getMailerEvent(1)));
        $report = self::getMailerMessage(1);
        self::assertNotNull($report);
        self::assertEmailTextBodyContains($report, 'Eingetragen von ' . $this->homeCaptain->person->fullName);
    }

    #[Test]
    public function matchesOfADraftScheduleAreNotMoved(): void
    {
        $category = $this->fixture->match->group?->category;
        self::assertNotNull($category);
        $this->fixture->match->placeInGroup(MatchGroupFactory::new()->draft()->create(['category' => $category]));
        save($this->fixture->match);
        $this->client->loginUser($this->homeCaptain);
        $this->client->request('GET', $this->url('/dates'));

        self::assertResponseStatusCodeSame(404);
    }

    private function request(string $date): void
    {
        $this->client->loginUser($this->homeCaptain);
        $this->client->request('GET', $this->url('/dates'));
        $this->client->submitForm('Anfrage senden', ['match_date_proposal[dates][0][date]' => $date]);
        self::assertResponseRedirects($this->url('/dates'));
    }

    /**
     * A captain who doesn't play in the team.
     */
    private static function captain(?Team $team): AppUser
    {
        self::assertNotNull($team);
        $person = PersonFactory::createOne();
        self::assertInstanceOf(Person::class, $person);
        $team->changeContact($person, $team->venue);
        save($team);

        return AppUserFactory::createOne(['person' => $person]);
    }

    /**
     * @return list<string>
     */
    private static function recipients(?MessageEvent $event): array
    {
        self::assertNotNull($event);

        return array_map(
            static fn($address): string => $address->getAddress(),
            array_values($event->getEnvelope()->getRecipients()),
        );
    }

    private static function lastMail(): ?MessageEvent
    {
        $events = self::getMailerEvents();

        return $events[array_key_last($events) ?? 0] ?? null;
    }

    private function url(string $suffix = ''): string
    {
        return sprintf('/match/%s%s', $this->fixture->match->id, $suffix);
    }
}
