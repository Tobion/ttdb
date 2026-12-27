<?php

declare(strict_types=1);

namespace App\Tests\Functional\ClubAdmin;

use App\Entity\Club;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

/**
 * Club homepage and logo in the club admin area and the TK admin; shown on the public club pages.
 */
#[ResetDatabase]
final class ClubProfileTest extends WebTestCase
{
    use NoMissingTranslationsTrait;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private KernelBrowser $client;
    private Club $club;
    private string $logoDir;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $logoDir = self::getContainer()->getParameter('app.club_logo_dir');
        \assert(is_string($logoDir), description: 'logo directory parameter');
        $this->logoDir = $logoDir;
        new Filesystem()->remove($this->logoDir);
        $this->club = ClubFactory::createOne(['name' => 'TTC Muster', 'shortName' => 'Muster', 'slug' => 'muster']);
    }

    #[\Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->logoDir);
        parent::tearDown();
    }

    #[Test]
    public function clubAdminSetsHomepageAndReplacesAndRemovesTheLogo(): void
    {
        $this->client->loginUser(AppUserFactory::new()->adminOf($this->club)->create());

        $this->client->request('GET', '/club-admin/muster');
        $this->client->enableProfiler();
        $crawler = $this->client->clickLink('Vereinsangaben');
        self::assertNoMissingTranslations($this->client);
        $form = $crawler->selectButton('Speichern')->form(['club_profile[homepage]' => 'www.ttc-muster.ch']);
        self::upload($form, 'club_profile[logo]', self::png());
        $this->client->submit($form);

        self::assertResponseRedirects('/club-admin/muster/profile');
        $club = refresh($this->club);
        self::assertSame('https://www.ttc-muster.ch', $club->homepage, 'The scheme is added');
        self::assertMatchesRegularExpression('/^muster-[0-9a-f]{8}\.png$/', (string) $club->logo);
        self::assertFileExists($this->logoDir . '/' . ($club->logo ?? ''));
        $first = (string) $club->logo;

        $crawler = $this->client->followRedirect();
        $form = $crawler->selectButton('Speichern')->form();
        self::upload($form, 'club_profile[logo]', self::png());
        $this->client->submit($form);
        $club = refresh($this->club);
        self::assertNotSame($first, $club->logo, 'A new file name, so browsers do not show the old logo');
        self::assertFileDoesNotExist($this->logoDir . '/' . $first);

        $this->client->request('GET', '/club/muster');
        self::assertSelectorExists(sprintf('.club-header img[src="/uploads/club-logos/%s"]', $club->logo));
        self::assertSelectorTextSame(
            '.club-header a[href="https://www.ttc-muster.ch"][target="_blank"]',
            'ttc-muster.ch (Website des Vereins in neuem Tab öffnen)',
        );
        $this->client->request('GET', '/region/' . $this->club->region->slug);
        self::assertSelectorExists('.club-list img.club-logo');

        $this->client->request('GET', '/club-admin/muster/profile');
        $this->client->submitForm('Speichern', ['club_profile[removeLogo]' => true, 'club_profile[homepage]' => '']);
        $club = refresh($this->club);
        self::assertNull($club->logo);
        self::assertNull($club->homepage);
        self::assertSame([], glob($this->logoDir . '/*'));
    }

    #[Test]
    public function rejectsOtherFilesAndInvalidHomepages(): void
    {
        $this->client->loginUser(AppUserFactory::new()->adminOf($this->club)->create());
        $text = sys_get_temp_dir() . '/club-logo-' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents($text, data: 'not an image');

        $crawler = $this->client->request('GET', '/club-admin/muster/profile');
        $form = $crawler->selectButton('Speichern')->form(['club_profile[homepage]' => 'ftp://example.ch']);
        self::upload($form, 'club_profile[logo]', $text);
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Das Logo muss ein PNG-, JPEG-, WebP- oder SVG-Bild sein.');
        self::assertSelectorTextContains('main', 'Bitte eine gültige Website-Adresse eingeben');
        self::assertNull(refresh($this->club)->logo);
        unlink($text);
    }

    #[Test]
    public function acceptsAnSvgLogo(): void
    {
        $this->client->loginUser(AppUserFactory::new()->adminOf($this->club)->create());
        // Without width/height, as many exported logos: the pixel limits don't apply to SVG.
        $svg = sys_get_temp_dir() . '/club-logo-' . bin2hex(random_bytes(4)) . '.svg';
        file_put_contents($svg, data: '<svg viewBox="0 0 10 10"><rect width="10" height="10" fill="red"/></svg>');

        $crawler = $this->client->request('GET', '/club-admin/muster/profile');
        self::assertSelectorExists('input[name="club_profile[logo]"][accept*="image/svg+xml"]');
        $form = $crawler->selectButton('Speichern')->form();
        self::upload($form, 'club_profile[logo]', $svg);
        $this->client->submit($form);

        self::assertResponseRedirects('/club-admin/muster/profile');
        $club = refresh($this->club);
        self::assertMatchesRegularExpression('/^muster-[0-9a-f]{8}\.svg$/', (string) $club->logo);
        self::assertFileExists($this->logoDir . '/' . ($club->logo ?? ''));

        $this->client->request('GET', '/club/muster');
        self::assertSelectorExists(sprintf('.club-header img[src="/uploads/club-logos/%s"]', $club->logo));
        unlink($svg);
    }

    #[Test]
    public function onlyTheClubsAdminsAndTheTkMayEditIt(): void
    {
        $this->client->loginUser(AppUserFactory::new()->adminOf(ClubFactory::createOne())->create());
        $this->client->request('GET', '/club-admin/muster/profile');
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function tkEditsHomepageAndLogoInTheAdmin(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $crawler = $this->client->request('GET', sprintf('/admin/club/%s/edit', $this->club->id->toRfc4122()));
        $form = $crawler->selectButton('Speichern')->form(['club[profile][homepage]' => 'https://muster.example']);
        self::upload($form, 'club[profile][logo]', self::png());
        $this->client->submit($form);

        self::assertResponseRedirects();
        $club = refresh($this->club);
        self::assertSame('https://muster.example', $club->homepage);
        self::assertFileExists($this->logoDir . '/' . ($club->logo ?? ''));

        $this->client->request('GET', '/admin/club');
        self::assertSelectorExists(sprintf('img[src*="%s"]', $club->logo));

        $this->client->request('GET', sprintf('/admin/club/%s/edit', $this->club->id->toRfc4122()));
        $this->client->submitForm('Speichern', ['club[profile][removeLogo]' => true]);
        self::assertNull(refresh($this->club)->logo);
    }

    private static function upload(Form $form, string $field, string $path): void
    {
        $input = $form[$field];
        \assert($input instanceof FileFormField, description: 'file input');
        $input->upload($path);
    }

    private static function png(): string
    {
        $path = sys_get_temp_dir() . '/club-logo-' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents($path, base64_decode(self::PNG, strict: true));

        return $path;
    }
}
