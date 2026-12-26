<?php

declare(strict_types=1);

namespace App\Tests\Functional\ClubAdmin;

use App\Entity\Club;
use App\Entity\Person;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\refresh;

/**
 * Club admins maintain the e-mail and mobile number of their registered players (SPEC §3).
 */
#[ResetDatabase]
final class PlayerEditTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;
    private Club $club;
    private Season $season;
    private Person $person;

    #[\Override]
    protected function setUp(): void
    {
        // After all registration deadlines.
        self::mockTime('2028-03-15 10:00');
        $this->client = static::createClient();
        $this->season = SeasonFactory::new()->forYear(2027)->current()->create();
        $this->season->changeRegistrationDeadlines(
            new \DateTimeImmutable('2027-06-30'),
            new \DateTimeImmutable('2028-01-31'),
        );
        $this->club = ClubFactory::createOne(['slug' => 'muster']);
        $this->person = PersonFactory::new(['firstName' => 'Anna', 'lastName' => 'Muster'])->withEmail(null)->create();
        flush_after(fn() => $this->person->changeContact(null, null, '044 111 11 11', '044 222 22 22'));
        $this->client->loginUser(AppUserFactory::new()->adminOf($this->club)->create());
    }

    #[Test]
    public function changesEmailAndMobileFromTheList(): void
    {
        $this->register($this->person, confirmed: true);

        $this->client->request('GET', '/club-admin/muster/players');
        self::assertSelectorTextContains('.hint', '1 Spieler ohne E-Mail-Adresse');
        self::assertSelectorTextContains('table', 'fehlt');
        $this->client->enableProfiler();
        $this->client->clickLink('Bearbeiten');
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorNotExists('.hint', 'no account, no note about the login');
        $this->client->submitForm('Speichern', [
            'player_person[email]' => 'Anna@Example.com',
            'player_person[phoneMobile]' => '079 123 45 67',
        ]);

        self::assertResponseRedirects('/club-admin/muster/players?season=zh-2027-28');
        $person = refresh($this->person);
        self::assertSame('anna@example.com', $person->email);
        self::assertSame('079 123 45 67', $person->phoneMobile);
        self::assertSame('044 111 11 11', $person->phoneBusiness, 'kept');
        self::assertSame('044 222 22 22', $person->phonePrivate, 'kept');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Anna Muster');
        self::assertSelectorTextContains('table', 'anna@example.com');
    }

    #[Test]
    public function theLoginEmailStaysTheSame(): void
    {
        $account = AppUserFactory::createOne(['person' => $this->person, 'email' => 'login@example.com']);
        $this->client->request('GET', $this->editUrl($this->register($this->person, confirmed: true)));
        self::assertSelectorTextContains('.hint', 'Der Spieler hat bereits ein Konto');

        $this->client->submitForm('Speichern', ['player_person[email]' => 'new@example.com']);

        self::assertResponseRedirects();
        self::assertSame('new@example.com', refresh($this->person)->email);
        self::assertSame('login@example.com', refresh($account)->email);

        // Back to the own login e-mail is no conflict.
        $this->client->request('GET', $this->editUrl($this->registrationOf($this->person)));
        $this->client->submitForm('Speichern', ['player_person[email]' => 'login@example.com']);
        self::assertResponseRedirects();
    }

    #[Test]
    public function rejectsTheContactAndLoginEmailOfOthers(): void
    {
        AppUserFactory::createOne([
            'email' => 'login@example.com',
            'person' => PersonFactory::new()->withEmail('contact@example.com'),
        ]);
        $url = $this->editUrl($this->register($this->person, confirmed: true));

        foreach (['Contact@example.com', 'Login@example.com'] as $email) {
            $this->client->request('GET', $url);
            $this->client->submitForm('Speichern', ['player_person[email]' => $email]);

            self::assertResponseStatusCodeSame(422, $email);
            self::assertSelectorTextContains('form.form', 'bereits bei einer anderen Person erfasst', $email);
        }

        self::assertNull(refresh($this->person)->email);
    }

    #[Test]
    public function anExistingPlayerIsHiddenUntilTheRegistrationIsConfirmed(): void
    {
        $other = PersonFactory::new()->withEmail('secret@example.com')->create();
        $registration = $this->register($other, confirmed: false, licence: 4711);

        $this->client->request('GET', '/club-admin/muster/players');
        self::assertSelectorTextNotContains('table', 'secret@example.com');
        self::assertSelectorTextNotContains('table', 'Bearbeiten');
        $this->client->request('GET', $this->editUrl($registration));
        self::assertResponseStatusCodeSame(403);

        // A new player entered by the club itself can be corrected right away.
        $this->client->request('GET', $this->editUrl($this->register($this->person, confirmed: false)));
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function onlyForTheOwnClubAndUntilTheSeasonIsOver(): void
    {
        $registration = $this->register($this->person, confirmed: true);
        $url = $this->editUrl($registration);
        $foreign = PlayerRegistrationFactory::createOne(['season' => $this->season]);
        $this->client->request('GET', $this->editUrl($foreign));
        self::assertResponseStatusCodeSame(404);

        self::mockTime('2028-12-01 10:00');
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/club-admin/muster/players?season=zh-2027-28');
        self::assertSelectorTextNotContains('table', 'E-Mail');

        self::mockTime('2028-03-15 10:00');
        $this->client->loginUser(AppUserFactory::new()->adminOf(ClubFactory::createOne())->create());
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(403);
    }

    private function register(Person $person, bool $confirmed, ?int $licence = null): PlayerRegistration
    {
        $factory = PlayerFactory::new(['person' => $person]);
        $licence ??= $confirmed ? 4279 : null;
        $registration = PlayerRegistrationFactory::createOne([
            'player' => null === $licence ? $factory : $factory->withLicenceNumber($licence),
            'club' => $this->club,
            'season' => $this->season,
        ]);

        if ($confirmed) {
            flush_after(static fn() => $registration->markConfirmed(new \DateTimeImmutable('2027-06-01'), null));
        }

        return $registration;
    }

    private function registrationOf(Person $person): PlayerRegistration
    {
        $player = PlayerFactory::repository()->findOneBy(['person' => $person]);
        $registration = PlayerRegistrationFactory::repository()->findOneBy(['player' => $player]);
        self::assertInstanceOf(PlayerRegistration::class, $registration);

        return $registration;
    }

    private function editUrl(PlayerRegistration $registration): string
    {
        return sprintf('/club-admin/muster/players/%s/edit', $registration->id);
    }
}
