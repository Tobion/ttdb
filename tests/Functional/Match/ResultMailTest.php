<?php

declare(strict_types=1);

namespace App\Tests\Functional\Match;

use App\Entity\AppUser;
use App\Entity\Person;
use App\Entity\Team;
use App\Factory\AppUserFactory;
use App\Factory\PersonFactory;
use App\Tests\Support\ResultMail;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

/**
 * The e-mail when the result of a league or cup match is entered (SPEC §2.2.3).
 */
#[ResetDatabase]
final class ResultMailTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private MatchFixture $fixture;
    private Person $homeCaptain;
    private Person $awayCaptain;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-09-07 23:00');
        $this->client = static::createClient();
        $this->fixture = new MatchFixture();
        $this->homeCaptain = $this->captain($this->fixture->match->homeTeam, 'Heidi');
        $this->awayCaptain = $this->captain($this->fixture->match->awayTeam, 'Gustav');
    }

    #[Test]
    public function theOtherCaptainIsToldWhenACaptainEntersTheResult(): void
    {
        $this->enter(AppUserFactory::createOne(['person' => $this->homeCaptain]), [
            'match_report[games][1][set1]' => '5',
            'match_report[games][1][set2]' => '-9',
            'match_report[games][1][set3]' => '10',
            'match_report[games][1][set4]' => '7',
            'match_report[lineup][Z]' => 'unknown',
            'match_report[remarks]' => 'Spät <b>begonnen</b>',
        ]);

        $email = $this->assertMailTo([$this->awayCaptain], 'Resultat eingetragen: Heim 1 – Gast 1 10:0');
        $url = '/match/' . $this->fixture->match->id->toRfc4122();

        foreach ([
            "Heim 1 – Gast 1 10:0\nMannschaftsmeisterschaft, Gruppe A1\n07.09.2027 20:00 Uhr\n",
            "\nHeim 1\nA: Heim1 Spieler\nB: Heim2 Spieler\nC: Heim3 Spieler\nDoppel: Heim1 Spieler / Heim2 Spieler\n",
            'Z: Unbekannter Spieler',
            "\nA-X: Heim1 Spieler – Gast1 Spieler 3:1 (11:5, 9:11, 12:10, 11:7)\nB-Y: ",
            'Bemerkungen: Spät <b>begonnen</b>',
            'Erfasst von Heidi Captain am 07.09.2027 23:00',
            $url . "\n",
            'innert 7 Tagen per E-Mail bei der TK',
            '/contact',
        ] as $expected) {
            self::assertEmailTextBodyContains($email, $expected);
        }

        self::assertEmailHtmlBodyContains($email, $url . '"');
        self::assertEmailHtmlBodyContains($email, '3:1 (11:5, 9:11, 12:10, 11:7)');
        self::assertEmailHtmlBodyContains($email, 'Spät &lt;b&gt;begonnen&lt;/b&gt;');
    }

    #[Test]
    public function bothCaptainsAreToldWhenAPlayerEntersTheResult(): void
    {
        $this->enter(AppUserFactory::createOne(['person' => $this->fixture->home[0]->person]));

        $this->assertMailTo([$this->homeCaptain, $this->awayCaptain], 'Resultat eingetragen: Heim 1 – Gast 1 10:0');
    }

    #[Test]
    public function bothCaptainsAreToldWhenTheTkEntersANoShow(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('Spielbericht speichern', ['match_report[noShow]' => 'away']);
        self::assertResponseRedirects($this->url());

        $email = $this->assertMailTo(
            [$this->homeCaptain, $this->awayCaptain],
            'Resultat eingetragen: Heim 1 – Gast 1 10:0',
        );
        self::assertEmailTextBodyContains($email, 'Forfait der Gastmannschaft');
        self::assertEmailHtmlBodyContains($email, 'Forfait der Gastmannschaft');
    }

    #[Test]
    public function changesAndCorrectionsSendNothing(): void
    {
        $user = AppUserFactory::createOne();
        $this->enter($user);
        self::assertEmailCount(1);

        $this->enter($user, ['match_report[games][1][set1]' => '5']);
        self::assertEmailCount(1, message: 'only the first entry');

        $this->enter(AppUserFactory::new()->tk()->create(), ['match_report[games][1][set1]' => '6']);
        self::assertEmailCount(1, message: 'only the first entry');
        self::assertNotNull(refresh($this->fixture->match)->adminChangedAt);
    }

    #[Test]
    public function allPlayersOfCupTeamsAreToldExceptWhoEnteredIt(): void
    {
        $this->fixture = new MatchFixture(cup: true, season: $this->fixture->match->competition->season);
        // Without an e-mail address: skipped.
        $person = $this->fixture->away[1]->person;
        $person->changeContact(null, null, null, null);
        save($person);

        $this->enter(AppUserFactory::createOne(['person' => $this->fixture->home[0]->person]));

        $this->assertMailTo(
            [$this->fixture->home[1]->person, $this->fixture->away[0]->person],
            'Resultat eingetragen: CupHeim 1 – CupGast 1 5:0',
        );
    }

    #[Test]
    public function theCaptainOfBothTeamsGetsItOnce(): void
    {
        $this->fixture->match->awayTeam?->changeContact($this->homeCaptain, null);
        save($this->fixture->match);

        $this->enter(AppUserFactory::createOne());

        $this->assertMailTo([$this->homeCaptain], 'Resultat eingetragen: Heim 1 – Gast 1 10:0');
    }

    #[Test]
    public function nobodyIsToldWhenOnlyTheReporterWouldBe(): void
    {
        $this->fixture->match->awayTeam?->changeContact($this->homeCaptain, null);
        save($this->fixture->match);

        $this->enter(AppUserFactory::createOne(['person' => $this->homeCaptain]));

        self::assertEmailCount(0);
    }

    #[Test]
    public function nobodyIsToldOnceTheSeasonIsOver(): void
    {
        self::mockTime(
            $this->fixture
                ->match
                ->competition
                ->season
                ->endsOn
                ->modify('+1 day'),
        );

        $this->enter(AppUserFactory::new()->tk()->create());

        self::assertEmailCount(0);
        self::assertTrue(refresh($this->fixture->match)->hasResult());
    }

    #[Test]
    public function aFailedSendingDoesNotFailTheSave(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', $this->url('/edit'));
        $this->client->disableReboot();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $attempts = 0;
        $dispatcher->addListener(MessageEvent::class, static function () use (&$attempts): never {
            ++$attempts;

            throw new TransportException('Relay down');
        });

        $this->client->submitForm('Spielbericht speichern', ['match_report[noShow]' => 'away']);

        self::assertResponseRedirects($this->url());
        self::assertSame(1, $attempts);
        self::assertTrue(refresh($this->fixture->match)->hasResult());
    }

    /**
     * @param list<Person> $persons
     */
    private function assertMailTo(array $persons, string $subject): Email
    {
        self::assertEmailCount(1);

        return ResultMail::assertSentTo($persons, $subject, self::getMailerEvent());
    }

    private function captain(?Team $team, string $firstName): Person
    {
        self::assertNotNull($team);
        $captain = PersonFactory::createOne(['firstName' => $firstName, 'lastName' => 'Captain']);
        $team->changeContact($captain, $team->venue);
        save($team);

        return $captain;
    }

    /**
     * Saves a report in which the home team wins every game 3:0, unless given otherwise.
     *
     * @param array<string, string> $fields
     */
    private function enter(AppUser $user, array $fields = []): void
    {
        $this->client->loginUser($user);
        $this->client->request('GET', $this->url('/edit'));
        $cup = 2 === count($this->fixture->home);
        $report = [];

        foreach ($cup ? ['A', 'B'] : ['A', 'B', 'C'] as $index => $position) {
            $report["match_report[lineup][{$position}]"] = $this->fixture->home[$index]->id->toRfc4122();
        }

        foreach ($cup ? ['Y', 'Z'] : ['X', 'Y', 'Z'] as $index => $position) {
            $report["match_report[lineup][{$position}]"] = $this->fixture->away[$index]->id->toRfc4122();
        }

        if (!$cup) {
            $report['match_report[doubles][home1]'] = $this->fixture->home[0]->id->toRfc4122();
            $report['match_report[doubles][home2]'] = $this->fixture->home[1]->id->toRfc4122();
            $report['match_report[doubles][away1]'] = $this->fixture->away[0]->id->toRfc4122();
            $report['match_report[doubles][away2]'] = $this->fixture->away[1]->id->toRfc4122();
        }

        for ($number = 1; $number <= ($cup ? 5 : 10); ++$number) {
            foreach ([1, 2, 3] as $set) {
                $report["match_report[games][{$number}][set{$set}]"] = '3';
            }
        }

        $this->client->submitForm('Spielbericht speichern', [...$report, ...$fields]);
        self::assertResponseRedirects($this->url());
    }

    private function url(string $suffix = ''): string
    {
        return sprintf('/match/%s%s', $this->fixture->match->id, $suffix);
    }
}
