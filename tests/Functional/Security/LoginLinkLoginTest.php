<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Factory\AppUserFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

/**
 * Logging in with a login link, and logging out.
 */
final class LoginLinkLoginTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    #[Test]
    public function loginLinkLogsInOnlyOnce(): void
    {
        $user = AppUserFactory::createOne(['email' => 'anna@example.com']);
        $link = $this->requestLinkUrl('anna@example.com');

        $this->client->request('GET', $link);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextSame('.site-account__toggle', $user->person->firstName);
        self::assertSelectorTextContains('.account-menu__name', $user->person->fullName);
        self::assertNotNull(refresh($user)->lastLoginAt);

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $link);
        $this->client->followRedirects();
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('.site-account', 'Anmelden');
    }

    #[Test]
    public function loginLinkExpiresAfter15Minutes(): void
    {
        self::mockTime('2027-07-01 10:00');
        AppUserFactory::createOne(['email' => 'anna@example.com']);
        $link = $this->requestLinkUrl('anna@example.com');

        self::mockTime('2027-07-01 10:16');
        $this->client->request('GET', $link);

        self::assertResponseRedirects('/login');
    }

    #[Test]
    public function logsOut(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', '/');

        $this->client->submitForm('Abmelden');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.site-account', 'Anmelden');
    }

    #[Test]
    public function loggedInUserIsRedirectedAwayFromLoginForm(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());

        $this->client->request('GET', '/login');

        self::assertResponseRedirects('/');
    }

    private function requestLinkUrl(string $email): string
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Anmeldelink senden', ['login_link_request[email]' => $email]);
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);

        $matches = [];
        self::assertSame(1, preg_match(
            '~http://localhost/login/check\?\S+~',
            (string) $message->getTextBody(),
            $matches,
        ));

        return $matches[0];
    }
}
