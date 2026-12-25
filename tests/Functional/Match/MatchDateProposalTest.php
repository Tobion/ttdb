<?php

declare(strict_types=1);

namespace App\Tests\Functional\Match;

use App\Domain\Match\Forfeit;
use App\Domain\MatchDate\ActingTeam;
use App\Domain\MatchDate\MatchDateProposals;
use App\Domain\MatchDate\ProposalStatus;
use App\Domain\MatchDate\ProposedDate;
use App\Entity\AppUser;
use App\Entity\MatchDateProposal;
use App\Entity\Player;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use App\Tests\Support\ResultMail;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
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
 * Cup teams propose dates to each other (SPEC §2.4 "Arranging the date").
 */
#[ResetDatabase]
final class MatchDateProposalTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    /** Placeholder of the stateless CSRF protection, which checks the origin of the request. */
    private const string STATELESS = 'csrf-token';

    private KernelBrowser $client;
    private MatchFixture $fixture;
    private AppUser $home;
    private AppUser $away;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-10-01 12:00');
        $this->client = static::createClient();
        $this->fixture = new MatchFixture(cup: true);
        $this->fixture->match->reschedule(null, null);
        save($this->fixture->match);
        $this->home = self::account($this->fixture->home[0]);
        $this->away = self::account($this->fixture->away[0]);
    }

    #[Test]
    public function theHomeTeamProposesAndTheAwayTeamAccepts(): void
    {
        $this->client->loginUser($this->home);
        $this->client->request('GET', $this->url('/dates'));
        self::assertInputValueSame(
            'match_date_proposal[dates][0][time]',
            (string) $this->fixture
                ->match
                ->homeTeam
                ?->venue
                ?->defaultStartTime
                ->format('H:i'),
            'usual start time of the home venue',
        );
        $this->client->submitForm('Vorschlag senden', [
            'match_date_proposal[dates][0][date]' => '2027-10-20',
            'match_date_proposal[dates][0][time]' => '19:30',
            'match_date_proposal[dates][2][date]' => '2027-10-27',
            'match_date_proposal[dates][2][time]' => '20:00',
            'match_date_proposal[note]' => 'Halle <erst> ab 19 Uhr offen',
        ]);

        self::assertResponseRedirects($this->url('/dates'));
        self::assertEmailCount(1);
        $email = ResultMail::assertSentTo(
            [$this->fixture->away[0]->person, $this->fixture->away[1]->person],
            'Terminvorschlag: CupHeim 1 – CupGast 1',
            self::lastMail(),
        );

        foreach ([
            'CupHeim1 Spieler schlägt für euer Cupspiel 2 Termine vor',
            'Mittwoch, 20.10.2027, 19:30 Uhr',
            'Mittwoch, 27.10.2027, 20:00 Uhr',
            $this->url('/dates'),
        ] as $expected) {
            self::assertEmailTextBodyContains($email, $expected);
            self::assertEmailHtmlBodyContains($email, $expected);
        }

        self::assertEmailTextBodyContains($email, 'Bemerkung: Halle <erst> ab 19 Uhr offen');
        self::assertEmailHtmlBodyContains($email, 'Halle &lt;erst&gt; ab 19 Uhr offen');
        self::assertNull(refresh($this->fixture->match)->scheduledAt, 'nothing is scheduled yet');

        // The proposing team can't accept its own proposal
        $this->client->followRedirect();
        self::assertSelectorTextContains('.date-proposal', 'Halle <erst> ab 19 Uhr offen');
        self::assertSelectorNotExists('.date-options button');

        $this->client->loginUser($this->away);
        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', $this->url('/dates'));
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorCount(2, '.date-options button');
        $this->client->submit($crawler->filter('.date-options li:nth-child(2) form')->form());

        self::assertResponseRedirects($this->url());
        self::assertEmailCount(2, message: 'proposal and agreement');
        $agreed = ResultMail::assertSentTo(
            [$this->fixture->home[0]->person, $this->fixture->home[1]->person, $this->fixture->away[1]->person],
            'Termin vereinbart: CupHeim 1 – CupGast 1',
            self::lastMail(),
        );
        self::assertEmailTextBodyContains(
            $agreed,
            'CupGast1 Spieler hat einen vorgeschlagenen Termin für euer Cupspiel angenommen',
        );
        $match = refresh($this->fixture->match);
        self::assertSame('2027-10-27 20:00', $match->scheduledAt?->format('Y-m-d H:i'));
        self::assertSame('Halle CupHeim', $match->venue?->name);
        self::assertTrue($match->dateAgreed);
        $proposal = $this->latest();
        self::assertSame(ProposalStatus::Accepted, $proposal->status);
        self::assertSame(
            [false, true],
            $proposal->options->map(static fn($option): bool => $option->accepted)->getValues(),
        );
    }

    #[Test]
    public function decliningTellsTheProposingTeamWhy(): void
    {
        $this->propose($this->home, '2027-10-20 19:30');
        $this->client->loginUser($this->away);
        $this->client->request('GET', $this->url('/dates'));
        $this->client->submitForm('Vorschlag ablehnen', ['note' => 'Herbstferien']);

        self::assertResponseRedirects($this->url());
        $email = ResultMail::assertSentTo(
            [$this->fixture->home[0]->person, $this->fixture->home[1]->person],
            'Kein Termin passt: CupHeim 1 – CupGast 1',
            self::lastMail(),
        );
        self::assertEmailTextBodyContains($email, 'Bemerkung: Herbstferien');
        self::assertSame(ProposalStatus::Declined, $this->latest()->status);

        $this->client->loginUser($this->home);
        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/dates'));
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains(
            '.notes',
            'CupGast1 Spieler hat den Vorschlag von CupHeim 1 am 01.10.2027 abgelehnt',
        );
        self::assertSelectorTextContains('.notes', 'Herbstferien');
    }

    #[Test]
    public function aCounterProposalReplacesTheOpenOne(): void
    {
        $first = $this->propose($this->home, '2027-10-20 19:30');
        $this->client->loginUser($this->away);
        $this->client->request('GET', $this->url('/dates'));
        $this->client->submitForm('Vorschlag senden', ['match_date_proposal[dates][0][date]' => '2027-11-03']);

        self::assertResponseRedirects($this->url('/dates'));
        self::assertSame(ProposalStatus::Replaced, refresh($first)->status);
        ResultMail::assertSentTo(
            [$this->fixture->home[0]->person, $this->fixture->home[1]->person],
            'Terminvorschlag: CupHeim 1 – CupGast 1',
            self::lastMail(),
        );

        // Now the home team answers
        $this->client->loginUser($this->home);
        $this->client->request('GET', $this->url());
        self::assertSelectorTextContains('.notes', 'CupGast 1 schlägt einen Termin vor.');
        $this->client->clickLink('Terminvorschlag ansehen');
        $this->client->submitForm('Annehmen');
        self::assertSame('2027-11-03', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d'));
    }

    #[Test]
    public function theProposingTeamChangesOrWithdrawsItsProposal(): void
    {
        $this->propose($this->home, '2027-10-20 19:30');
        $this->client->loginUser(self::account($this->fixture->home[1]));
        $this->client->request('GET', $this->url('/dates'));
        self::assertInputValueSame('match_date_proposal[dates][0][date]', '2027-10-20', 'prefilled with the open one');
        $this->client->submitForm('Vorschlag zurückziehen');

        self::assertResponseRedirects($this->url());
        self::assertSame(ProposalStatus::Withdrawn, $this->latest()->status);
        ResultMail::assertSentTo(
            [$this->fixture->away[0]->person, $this->fixture->away[1]->person],
            'Terminvorschlag zurückgezogen: CupHeim 1 – CupGast 1',
            self::lastMail(),
        );
    }

    #[Test]
    public function theOldDateStandsUntilANewOneIsAccepted(): void
    {
        $match = $this->fixture->match;
        $match->agreeDate(new \DateTimeImmutable('2027-10-13 19:30'), null);
        save($match);
        $proposal = $this->propose($this->home, '2027-10-20 19:30');
        self::assertSame('2027-10-13', refresh($match)->scheduledAt?->format('Y-m-d'));

        $this->client->loginUser($this->away);
        $this->client->request('GET', $this->url('/dates'));
        self::assertSelectorTextContains('.date-proposal', 'Bis zu einer Einigung gilt der bisherige Termin.');
        $this->client->submitForm('Annehmen');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.match-header', 'Verschoben vom 13.10.2027 19:30');
        self::assertSame(ProposalStatus::Accepted, refresh($proposal)->status);
    }

    #[Test]
    public function onlyTheOtherTeamAnswersAndOnlyTheOwnWithdraws(): void
    {
        $proposal = $this->propose($this->home, '2027-10-20 19:30');
        $accept = sprintf('/dates/%s/accept/%s', $proposal->id, $this->option($proposal));
        $decline = sprintf('/dates/%s/decline', $proposal->id);
        $withdraw = sprintf('/dates/%s/withdraw', $proposal->id);

        foreach ([
            [$this->home, $accept],
            [$this->home, $decline],
            [$this->away, $withdraw],
            [AppUserFactory::createOne(), $accept],
            [AppUserFactory::new()->tk()->create(), $accept],
            [AppUserFactory::new()->tk()->create(), $withdraw],
        ] as [$user, $path]) {
            $this->client->loginUser($user);
            $this->post($path);
            self::assertResponseStatusCodeSame(403, $path);
        }

        self::assertTrue(refresh($proposal)->isOpen());
    }

    #[Test]
    public function aForeignSiteCannotAnswer(): void
    {
        $proposal = $this->propose($this->home, '2027-10-20 19:30');
        $this->client->loginUser($this->away);
        $this->client->request(
            'POST',
            $this->url(sprintf('/dates/%s/decline', $proposal->id)),
            [
                '_token' => self::STATELESS,
            ],
            server: ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_REFERER' => 'https://evil.example/'],
        );

        self::assertTrue(refresh($proposal)->isOpen());
    }

    #[Test]
    public function theTkSeesTheProposalAndTheAdminOfACommonClubActsForBothTeams(): void
    {
        $this->propose($this->home, '2027-10-20 19:30');
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->url('/dates'));
        self::assertSelectorExists('.date-proposal');
        self::assertSelectorNotExists('.date-proposal form');
        self::assertSelectorNotExists('form[name="match_date_proposal"]');

        $admin = AppUserFactory::createOne();

        foreach ([$this->fixture->match->homeTeam, $this->fixture->match->awayTeam] as $team) {
            self::assertNotNull($team);
            $admin->makeAdminOf($team->club);
        }

        save($admin);
        $this->client->loginUser($admin);
        $this->client->request('GET', $this->url('/dates'));
        self::assertSelectorExists('.date-options button');
        self::assertSelectorTextContains('.date-proposal', 'Vorschlag zurückziehen');
    }

    #[Test]
    public function aProposalAnsweredMeanwhileCannotBeAccepted(): void
    {
        $proposal = $this->propose($this->home, '2027-10-20 19:30');
        $this->client->loginUser($this->away);
        $crawler = $this->client->request('GET', $this->url('/dates'));
        $form = $crawler->selectButton('Annehmen')->form();
        $this->service()->withdraw(refresh($proposal), $this->home);

        $this->client->submit($form);
        self::assertResponseRedirects($this->url());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Dieser Vorschlag ist nicht mehr offen.');
        self::assertNull(refresh($this->fixture->match)->scheduledAt);
    }

    #[Test]
    public function aPassedDateCannotBeAccepted(): void
    {
        $proposal = $this->propose($this->home, '2027-10-20 19:30', '2027-10-27 19:30');
        $option = $this->option($proposal);
        self::mockTime('2027-10-21 12:00');
        $this->client->loginUser($this->away);
        $this->client->request('GET', $this->url('/dates'));
        self::assertSelectorCount(1, '.date-options button');
        self::assertSelectorTextContains('.date-options li:first-child', 'vorbei');

        $this->post(sprintf('/dates/%s/accept/%s', $proposal->id, $option));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Dieser Termin ist schon vorbei.');
        self::assertTrue(refresh($proposal)->isOpen());
    }

    /**
     * @param \Closure(TeamMatch): void $change
     */
    #[Test]
    #[DataProvider('endings')]
    public function aProposalEndsWhenItIsNoLongerNeeded(\Closure $change): void
    {
        $proposal = $this->propose($this->home, '2027-10-20 19:30');
        $match = refresh($this->fixture->match);
        $change($match);
        save($match);

        self::assertSame(ProposalStatus::Ended, refresh($proposal)->status);
    }

    /**
     * @return iterable<string, array{\Closure(TeamMatch): void}>
     */
    public static function endings(): iterable
    {
        $date = new \DateTimeImmutable('2027-10-22 19:30');

        yield 'date set by the TK' => [static fn(TeamMatch $match) => $match->reschedule($date, null)];
        yield 'date entered by a team' => [static fn(TeamMatch $match) => $match->agreeDate($date, null)];
        yield 'result' => [static fn(TeamMatch $match) => $match->forfeit(Forfeit::Away)];
        yield 'cancelled' => [static fn(TeamMatch $match) => $match->cancel()];
        yield 'other pairing' => [
            static fn(TeamMatch $match) => $match->pairCupTeams($match->awayTeam, $match->homeTeam),
        ];
    }

    #[Test]
    public function warnsOfBlockedDatesAFullVenueAndOtherMatches(): void
    {
        $season = $this->fixture->match->competition->season;
        $season->addBlockedDate(
            new \DateTimeImmutable('2027-10-20'),
            new \DateTimeImmutable('2027-10-22'),
            'Herbstferien',
        );
        save($season);
        // A league match of a cup player, in the hall of the cup match
        $league = new MatchFixture(season: $season);
        $team = $league->match->homeTeam;
        self::assertNotNull($team);
        $team->replacePlayers([$this->fixture->home[0]]);
        save($team);
        $league->match->reschedule(new \DateTimeImmutable('2027-10-20 20:00'), $this->fixture->match->homeTeam?->venue);
        save($league->match);

        $this->propose($this->home, '2027-10-20 19:30', '2027-10-28 19:30');
        $this->client->loginUser($this->away);
        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/dates'));

        self::assertNoMissingTranslations($this->client);
        $blocked = '.date-options li:first-child';
        self::assertSelectorTextContains($blocked, 'Gesperrt: Herbstferien');
        self::assertSelectorTextContains($blocked, 'Halle CupHeim ist an diesem Tag schon besetzt.');
        self::assertSelectorTextContains($blocked, 'CupHeim1 Spieler: an diesem Tag schon ein Spiel (Heim 1 – Gast 1)');
        self::assertSelectorNotExists('.date-options li:nth-child(2) .hint');
        self::assertSelectorCount(2, '.date-options button', 'warnings never prevent anything');
    }

    #[Test]
    public function datesAfterTheDeadlineOfTheRoundAreMarkedButPossible(): void
    {
        $match = $this->fixture->match;
        $category = $match->homeTeam?->category;
        self::assertNotNull($category);
        $match->placeInBracket($category, 1, 0);
        $category->publishBracket(new \DateTimeImmutable('2027-09-01'));
        $category->changeRoundDeadline(1, new \DateTimeImmutable('2027-10-29'));
        save($category);
        save($match);
        // On the last day is in time
        $this->propose($this->home, '2027-10-29 19:30', '2027-10-30 19:30');

        $this->client->loginUser($this->away);
        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/dates'));
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('.match-meta', 'zu spielen bis Fr. 29.10.2027');
        self::assertSelectorNotExists('.date-options li:first-child .hint');
        self::assertSelectorTextContains(
            '.date-options li:nth-child(2) .hint',
            'Zu spät: Die Runde ist bis 29.10.2027 zu spielen.',
        );
        $this->client->submitForm('Termin speichern', ['match_date[scheduledAt]' => '2027-11-02T19:30']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Achtung: Die Runde ist bis 29.10.2027 zu spielen.');
    }

    /**
     * @param array<string, string> $fields
     */
    #[Test]
    #[DataProvider('invalidProposals')]
    public function invalidProposalsAreNotSent(array $fields, string $error): void
    {
        $this->client->loginUser($this->home);
        $this->client->request('GET', $this->url('/dates'));
        $this->client->submitForm('Vorschlag senden', array_combine(
            array_map(
                static fn(string $field): string => 'match_date_proposal[dates][0]' . $field,
                array_keys($fields),
            ),
            $fields,
        ));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="match_date_proposal"]', $error);
        self::assertSame(0, repository(MatchDateProposal::class)->count());
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidProposals(): iterable
    {
        yield 'no date' => [[], 'Bitte mindestens ein Datum angeben.'];
        yield 'no time' => [['[date]' => '2027-10-20', '[time]' => ''], 'Bitte die Zeit angeben.'];
        yield 'past' => [['[date]' => '2027-09-30'], 'Der Termin muss in der Zukunft liegen.'];
        yield 'after the season' => [['[date]' => '2029-01-10'], 'vor dem Saisonende'];
    }

    private function propose(AppUser $by, string ...$dates): MatchDateProposal
    {
        $match = refresh($this->fixture->match);
        $by = refresh($by);
        $team = ActingTeam::of($match, $by);
        self::assertNotNull($team);
        $proposed = [];

        foreach ($dates as $date) {
            $proposed[] = new ProposedDate(new \DateTimeImmutable($date), $match->homeTeam?->venue);
        }

        return $this->service()->propose($match, $team, $proposed, null, $by);
    }

    private static function lastMail(): ?MessageEvent
    {
        $events = self::getMailerEvents();

        return $events[array_key_last($events) ?? 0] ?? null;
    }

    private function service(): MatchDateProposals
    {
        $service = self::getContainer()->get(MatchDateProposals::class);
        self::assertInstanceOf(MatchDateProposals::class, $service);

        return $service;
    }

    private function latest(): MatchDateProposal
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $proposals = $entityManager->getRepository(MatchDateProposal::class)->findBy([], [
            'proposedAt' => 'DESC',
            'id' => 'DESC',
        ]);
        self::assertNotSame([], $proposals);
        $entityManager->refresh($proposals[0]);

        return $proposals[0];
    }

    /** Id of the first date. */
    private function option(MatchDateProposal $proposal): string
    {
        $option = $proposal->options->first();
        self::assertNotFalse($option);

        return $option->id->toRfc4122();
    }

    private function post(string $path): void
    {
        $this->client->request(
            'POST',
            $this->url($path),
            ['_token' => self::STATELESS],
            server: [
                'HTTP_ORIGIN' => 'http://localhost',
            ],
        );
    }

    private static function account(Player $player): AppUser
    {
        return AppUserFactory::createOne(['person' => $player->person]);
    }

    private function url(string $suffix = ''): string
    {
        return sprintf('/match/%s%s', $this->fixture->match->id, $suffix);
    }
}
