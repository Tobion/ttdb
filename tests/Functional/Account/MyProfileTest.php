<?php

declare(strict_types=1);

namespace App\Tests\Functional\Account;

use App\Factory\AppUserFactory;
use App\Factory\PlayerFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * /me – the installed app's shortcut to the user's own player page.
 */
#[ResetDatabase]
final class MyProfileTest extends WebTestCase
{
    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    #[Test]
    public function aVisitorLogsInFirstAndThenGetsTheirPlayerPage(): void
    {
        $player = PlayerFactory::createOne();
        AppUserFactory::createOne(['person' => $player->person, 'email' => 'anna@example.com']);

        $this->client->request('GET', '/me');
        self::assertResponseRedirects('/login');

        $this->client->followRedirect();
        $this->client->submitForm('Anmeldelink senden', ['login_link_request[email]' => 'anna@example.com']);
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        $matches = [];
        self::assertSame(1, preg_match(
            '~http://localhost/login/check\?\S+~',
            (string) $message->getTextBody(),
            $matches,
        ));

        $this->client->request('GET', $matches[0]);
        self::assertResponseRedirects('http://localhost/me');
        $this->client->followRedirect();
        self::assertResponseRedirects(sprintf('/player/%s', $player->id->toRfc4122()));
    }

    #[Test]
    public function anAccountWithoutPlayerPageLandsOnTheStartPage(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());

        $this->client->request('GET', '/me');

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'Zu deinem Konto gibt es keine Spielerseite');
    }
}
