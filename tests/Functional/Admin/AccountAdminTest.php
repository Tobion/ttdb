<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\AppUser;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\PersonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

#[ResetDatabase]
final class AccountAdminTest extends WebTestCase
{
    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
    }

    #[Test]
    public function createsClubAdminForNewPerson(): void
    {
        $club = ClubFactory::createOne();

        $this->client->request('GET', '/admin/app-user/new');
        $this->client->submitForm('Speichern', [
            'account[firstName]' => 'Berta',
            'account[lastName]' => 'Chef',
            'account[email]' => 'Berta@Example.com',
            'account[clubs]' => [$club->id->toRfc4122()],
        ]);

        self::assertResponseRedirects();
        $user = $this->user('berta@example.com');
        self::assertSame('Berta Chef', $user->person->fullName);
        self::assertSame('berta@example.com', $user->person->email);
        self::assertTrue($user->isAdminOf($club));
        self::assertFalse($user->tk);
    }

    #[Test]
    public function createsTkAccountForExistingPerson(): void
    {
        $person = PersonFactory::createOne(['firstName' => 'Anna', 'lastName' => 'Muster']);

        $this->client->request('GET', '/admin/app-user/new');
        $this->client->submitForm('Speichern', [
            'account[person]' => $person->id->toRfc4122(),
            'account[email]' => 'anna@example.com',
            'account[tk]' => true,
        ]);

        self::assertResponseRedirects();
        $user = $this->user('anna@example.com');
        self::assertTrue($user->person->id->equals($person->id));
        self::assertTrue($user->tk);
    }

    #[Test]
    public function validatesNamesAndUniqueEmail(): void
    {
        AppUserFactory::createOne(['email' => 'taken@example.com']);

        $this->client->request('GET', '/admin/app-user/new');
        $this->client->submitForm('Speichern', ['account[email]' => 'taken@example.com']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Für diese E-Mail-Adresse gibt es bereits ein Konto.');
        self::assertSelectorTextContains('body', 'Bitte Vor- und Nachname eingeben');
    }

    #[Test]
    public function theEmailOfAnotherPersonIsRejected(): void
    {
        $person = PersonFactory::new()->withEmail('anna@example.com')->create();

        $this->client->request('GET', '/admin/app-user/new');
        $this->client->submitForm('Speichern', [
            'account[firstName]' => 'Anna',
            'account[lastName]' => 'Muster',
            'account[email]' => 'Anna@Example.com',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'bereits bei einer anderen Person erfasst');

        // The person itself can get the account.
        $this->client->submitForm('Speichern', [
            'account[person]' => $person->id->toRfc4122(),
            'account[firstName]' => '',
            'account[lastName]' => '',
            'account[email]' => 'Anna@Example.com',
        ]);

        self::assertResponseRedirects();
        self::assertTrue($this->user('anna@example.com')->person->id->equals($person->id));
    }

    #[Test]
    public function removesClubAdminRights(): void
    {
        $club = ClubFactory::createOne();
        $user = AppUserFactory::new()->adminOf($club)->create(['email' => 'chef@example.com']);

        $crawler = $this->client->request('GET', sprintf('/admin/app-user/%s/edit', $user->id));
        $form = $crawler->selectButton('Speichern')->form();
        $checkbox = $form['account[clubs][0]'];
        self::assertInstanceOf(ChoiceFormField::class, $checkbox);
        $checkbox->untick();
        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertFalse($this->user('chef@example.com')->isAdminOf($club));
    }

    #[Test]
    public function theListShowsContactEmailsThatDifferFromTheLogin(): void
    {
        $account = static fn(string $login, ?string $contact): AppUser => AppUserFactory::createOne([
            'email' => $login,
            'person' => PersonFactory::new()->withEmail($contact),
        ]);
        $same = $account('same@example.com', 'same@example.com');
        $other = $account('login@example.com', 'contact@example.com');
        $none = $account('only-login@example.com', null);

        $crawler = $this->client->request('GET', '/admin/app-user');

        self::assertResponseIsSuccessful();
        $row = static fn(AppUser $user): string => $crawler->filter(sprintf('tr[data-id="%s"]', $user->id))->text();
        self::assertStringContainsString('same@example.com', $row($same));
        self::assertStringNotContainsString('Kontakt', $row($same));
        self::assertStringContainsString('Kontakt: contact@example.com', $row($other));
        self::assertStringContainsString('Keine Kontakt-E-Mail', $row($none));
    }

    #[Test]
    public function sendsLoginLink(): void
    {
        $user = AppUserFactory::createOne(['email' => 'chef@example.com']);

        $crawler = $this->client->request('GET', '/admin/app-user');
        $this->client->submit(
            $crawler->filter(sprintf('form[action*="/admin/app-user/%s/send-login-link"]', $user->id))->form(),
        );

        self::assertEmailCount(1);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Anmeldelink an chef@example.com gesendet.');
    }

    private function user(string $email): AppUser
    {
        $user = AppUserFactory::repository()->findOneBy(['email' => $email]);
        self::assertInstanceOf(AppUser::class, $user);

        return refresh($user);
    }
}
