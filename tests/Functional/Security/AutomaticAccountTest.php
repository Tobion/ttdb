<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Entity\AppUser;
use App\Entity\Person;
use App\Entity\Season;
use App\Factory\AppUserFactory;
use App\Factory\CompetitionFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;

/**
 * Registered players and captains get their account when they first request a login link (SPEC §3).
 */
#[ResetDatabase]
final class AutomaticAccountTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private Season $season;
    private Person $person;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-10-15 10:00');
        $this->client = static::createClient();
        $this->season = SeasonFactory::new()->forYear(2027)->current()->create();
        $this->person = PersonFactory::new(['firstName' => 'Anna'])->withEmail('anna@example.com')->create();
    }

    #[Test]
    public function aRegisteredPlayerLogsInWithoutTheTk(): void
    {
        $this->register($this->season);

        $this->requestLink('Anna@Example.com');

        self::assertResponseRedirects('/login/sent');
        self::assertEmailCount(1);
        $link = $this->link();
        self::assertNotNull($link);
        $user = $this->account();
        self::assertNotNull($user);
        self::assertSame('anna@example.com', $user->email);
        self::assertSame([AppUser::ROLE_USER], $user->getRoles());

        $this->client->request('GET', $link);
        $this->client->followRedirect();
        self::assertSelectorTextSame('.site-account__toggle', 'Anna');

        // The next time it is the same account.
        $this->client->getCookieJar()->clear();
        $sent = count(self::getMailerMessages());
        $this->requestLink('anna@example.com');
        self::assertEmailCount($sent + 1);
        self::assertSame(1, AppUserFactory::repository()->count([]));
    }

    #[Test]
    public function aPlayerRegisteredForTheNextSeasonAlreadyCan(): void
    {
        $this->register(SeasonFactory::new()->forYear(2028)->create());

        $this->requestLink('anna@example.com');

        self::assertNotNull($this->link());
    }

    #[Test]
    public function aCaptainWhoIsNotAPlayerCanToo(): void
    {
        $team = TeamFactory::createOne(['competition' => CompetitionFactory::createOne(['season' => $this->season])]);
        flush_after(fn() => $team->changeContact($this->person, null));

        $this->requestLink('anna@example.com');

        self::assertNotNull($this->link());
        self::assertNotNull($this->account());
    }

    #[Test]
    public function othersGetNoAccount(): void
    {
        // Neither player nor captain.
        $this->requestLink('anna@example.com');
        self::assertResponseRedirects('/login/sent', message: 'the same answer as for everybody');
        self::assertEmailCount(0);

        // Registered, but not confirmed by the TK.
        $this->register($this->season, confirmed: false);
        $this->requestLink('anna@example.com');
        self::assertEmailCount(0);

        self::assertNull($this->account());
    }

    #[Test]
    public function aPlayerOfAPastSeasonGetsNoAccount(): void
    {
        $this->register(SeasonFactory::new()->forYear(2026)->create());

        $this->requestLink('anna@example.com');

        self::assertEmailCount(0);
        self::assertNull($this->account());
    }

    #[Test]
    public function aContactAddressNeverOpensAnAccountWithAnotherLogin(): void
    {
        $this->register($this->season);
        AppUserFactory::createOne(['person' => $this->person, 'email' => 'login@example.com']);

        $this->requestLink('anna@example.com');

        self::assertResponseRedirects('/login/sent');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'to', 'anna@example.com');
        self::assertNull($this->link(), 'no login link');
        self::assertEmailTextBodyContains($email, 'Dein Konto verwendet aber eine andere Adresse.');
        self::assertEmailTextBodyNotContains($email, 'login@example.com');
        self::assertEmailHtmlBodyContains($email, 'Hallo Anna');
        self::assertEmailHtmlBodyNotContains($email, '/login/check');
        self::assertSame('login@example.com', $this->account()?->email);
    }

    private function register(Season $season, bool $confirmed = true): void
    {
        $registration = PlayerRegistrationFactory::createOne([
            'player' => PlayerFactory::new(['person' => $this->person])->withLicenceNumber(4279),
            'season' => $season,
        ]);

        if ($confirmed) {
            flush_after(static fn() => $registration->markConfirmed(new \DateTimeImmutable('2027-06-01'), null));
        }
    }

    private function requestLink(string $email): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Anmeldelink senden', ['login_link_request[email]' => $email]);
    }

    private function link(): ?string
    {
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        $matches = [];
        preg_match('~http://localhost/login/check\?\S+~', (string) $message->getTextBody(), $matches);

        return $matches[0] ?? null;
    }

    private function account(): ?AppUser
    {
        return AppUserFactory::repository()->findOneBy(['person' => $this->person]);
    }
}
