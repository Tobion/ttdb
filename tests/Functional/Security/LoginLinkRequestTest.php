<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use App\Factory\AppUserFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Requesting a login link (magic link) by email.
 */
final class LoginLinkRequestTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    #[Test]
    public function showsLoginForm(): void
    {
        $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Anmelden');
        self::assertSelectorExists('input[type="email"][name="login_link_request[email]"]');
    }

    #[Test]
    public function sendsLoginLinkToKnownUser(): void
    {
        AppUserFactory::createOne(['email' => 'anna@example.com']);

        $this->requestLink('Anna@Example.com ');

        self::assertResponseRedirects('/login/sent');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'to', 'anna@example.com');
        self::assertEmailHtmlBodyContains($email, '/login/check?user=');
        self::assertEmailTextBodyContains($email, 'nur einmal verwendet');
        // Designed HTML version with the button and the embedded icon (no external image).
        self::assertEmailHtmlBodyContains($email, 'Jetzt anmelden');
        self::assertEmailHtmlBodyContains($email, 'src="cid:');
        self::assertEmailAttachmentCount($email, 1);
    }

    #[Test]
    public function doesNotRevealUnknownAddresses(): void
    {
        $this->requestLink('nobody@example.com');

        self::assertResponseRedirects('/login/sent');
        self::assertEmailCount(0);
    }

    #[Test]
    public function rejectsInvalidAddress(): void
    {
        $this->requestLink('not-an-email');

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    #[Test]
    public function limitsRequestsPerAddress(): void
    {
        AppUserFactory::createOne(['email' => 'anna@example.com']);

        for ($i = 0; $i < 5; ++$i) {
            $this->requestLink('anna@example.com');
            self::assertResponseRedirects('/login/sent');
        }

        $this->requestLink('anna@example.com');

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('[role="alert"]', 'Zu viele Anfragen');
    }

    private function requestLink(string $email): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Anmeldelink senden', ['login_link_request[email]' => $email]);
    }
}
