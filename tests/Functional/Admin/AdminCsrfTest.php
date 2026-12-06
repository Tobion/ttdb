<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

/**
 * Admin forms and the admin logout work without the app's csrf-protection JavaScript (EasyAdmin pages
 * don't load it), also after the session used the stateless double-submit on the public site.
 */
final class AdminCsrfTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
    }

    #[Test]
    public function adminFormsAfterTheSessionUsedTheStatelessDoubleSubmit(): void
    {
        $club = ClubFactory::createOne(['name' => 'TTC Alt', 'shortName' => 'Alt']);
        $crawler = $this->client->request('GET', sprintf('/admin/club/%s/edit', $club->id->toRfc4122()));
        self::assertGreaterThan(
            22,
            strlen((string) $crawler->filter('input[name="club[_token]"]')->attr('value')),
            'A real (session) token, not the stateless placeholder',
        );
        $this->usedDoubleSubmitBefore();

        $this->client->submitForm('Speichern', ['club[name]' => 'TTC Neu']);

        self::assertResponseRedirects();
        self::assertSame('TTC Neu', refresh($club)->name);
    }

    #[Test]
    public function adminLogoutAfterTheSessionUsedTheStatelessDoubleSubmit(): void
    {
        $crawler = $this->client->request('GET', '/admin');
        $logout = $crawler->filter('a[href*="/logout"]')->attr('href');
        self::assertNotNull($logout);
        $this->usedDoubleSubmitBefore();

        $this->client->request('GET', $logout);

        self::assertResponseRedirects();
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/login', message: 'Logged out');
    }

    #[Test]
    public function logoutWithoutValidTokenIsRejected(): void
    {
        $this->client->request('GET', '/logout?_csrf_token=forged');

        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful('Still logged in');
    }

    /**
     * What Symfony records after a public form was submitted with the JavaScript double-submit (origin
     * and double-submit, for unsafe and safe requests).
     */
    private function usedDoubleSubmitBefore(): void
    {
        $session = $this->client->getRequest()->getSession();
        $session->set('csrf-token', 3 | (3 << 8));
        $session->save();
    }
}
