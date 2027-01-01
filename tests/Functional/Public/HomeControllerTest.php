<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Factory\AppUserFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class HomeControllerTest extends WebTestCase
{
    #[Test]
    public function homePageRendersInGerman(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Firmensport Tischtennis');
        self::assertSelectorExists('html[lang="de-CH"]');
    }

    #[Test]
    public function thePageHasItsIconAndManifest(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertSelectorExists('head link[rel="icon"][href="/favicon.svg"][type="image/svg+xml"]');
        // Next to the name in the header, too; decorative, the link is named by its text.
        self::assertSelectorExists('a.site-header__brand[href="/"] img[src="/favicon.svg"][alt=""]');
        self::assertSelectorTextSame('a.site-header__brand', 'Firmensport Tischtennis');
        self::assertSelectorExists('head link[rel="apple-touch-icon"][href="/apple-touch-icon.png"]');
        self::assertSelectorExists('head link[rel="manifest"][href="/site.webmanifest"]');
        // Description and link preview (Open Graph) with the icon as image.
        self::assertSelectorExists('head meta[name="description"][content*="SFFS-Firmensport-Tischtennis"]');
        self::assertSelectorExists('head meta[property="og:title"][content="Firmensport Tischtennis"]');
        self::assertSelectorExists('head meta[property="og:image"][content$="/icon-512.png"]');

        $public = dirname(__DIR__, 3) . '/public/';
        $manifest = (string) file_get_contents($public . 'site.webmanifest');
        self::assertJson($manifest);
        // Installable as an app (not only a shortcut): a display mode other than "browser"; minimal-ui keeps
        // back and reload.
        self::assertStringContainsString('"display": "minimal-ui"', $manifest);
        // The installed app's name (the site itself stays «Firmensport Tischtennis»).
        self::assertStringContainsString('"name": "Matchblatt online"', $manifest);
        self::assertStringContainsString('"short_name": "Matchblatt"', $manifest);
        // App shortcuts (long press on the icon, right click in the taskbar): the user's player page, players, clubs.
        // Each with its own icon (else Android shows an empty one), maskable for the launcher's circle.
        /** @var array{shortcuts: list<array{url: string, icons?: list<array{src: string, purpose?: string}>}>} $data */
        $data = json_decode($manifest, associative: true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame(['/me', '/players', '/region/zh'], array_column($data['shortcuts'], 'url'));

        RegionFactory::zurich();

        foreach ($data['shortcuts'] as $shortcut) {
            $client->request('GET', $shortcut['url']);
            self::assertTrue(
                $client->getResponse()->isSuccessful() || $client->getResponse()->isRedirect(),
                $shortcut['url'],
            );
            $icons = $shortcut['icons'] ?? [];
            self::assertContains('maskable', array_column($icons, 'purpose'), $shortcut['url']);

            foreach ($icons as $icon) {
                self::assertFileExists($public . ltrim($icon['src'], '/'));
            }
        }
        self::assertStringContainsString('/icon-192.png', $manifest);
        self::assertStringContainsString('/icon-512.png', $manifest);
        self::assertStringContainsString('/icon-maskable-512.png', $manifest);

        foreach ([
            'favicon.svg',
            'favicon.ico',
            'favicon-32.png',
            'apple-touch-icon.png',
            'icon-192.png',
            'icon-512.png',
            'icon-maskable-512.png',
        ] as $file) {
            self::assertFileExists($public . $file);
        }

        // Search engines stay out of the administration, the login and the forms.
        $robots = (string) file_get_contents($public . 'robots.txt');
        self::assertStringContainsString('Disallow: /admin', $robots);
        self::assertStringContainsString('Disallow: /club-admin', $robots);
        self::assertStringContainsString('Disallow: /login', $robots);
    }

    #[Test]
    public function theFooterOffersLightAndDarkMode(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        // Shown by theme_controller.js (hidden without JavaScript); the choice is applied in the <head>.
        self::assertSelectorExists('footer .theme-switch[data-controller="theme"][hidden]');
        self::assertSame(
            ['Automatisch', 'Hell', 'Dunkel'],
            $client
                ->getCrawler()
                ->filter('.theme-switch button')
                ->each(static fn($button): string => $button->text()),
        );
        // Narrow screens show only icons: the words stay as tooltip.
        self::assertSame(
            ['Automatisch', 'Hell', 'Dunkel'],
            $client
                ->getCrawler()
                ->filter('.theme-switch button:has(svg.theme-switch__icon)')
                ->each(static fn($button): ?string => $button->attr('title')),
        );
        self::assertSelectorExists('head script[nonce][data-turbo-eval="false"]');
        // The browser bars in the colour of the header, per scheme; the switch sets them to the chosen one.
        self::assertSame(
            ['(prefers-color-scheme: light)' => '#f5f6f8', '(prefers-color-scheme: dark)' => '#1c1f24'],
            array_column(
                $client
                    ->getCrawler()
                    ->filter('head meta[name="theme-color"]')
                    ->each(static fn($meta): array => [$meta->attr('media'), $meta->attr('data-color')]),
                1,
                0,
            ),
        );
    }

    #[Test]
    public function withoutCurrentSeasonTheSeasonsAreListed(): void
    {
        $client = static::createClient();
        SeasonFactory::new()->forYear(2025)->create();
        SeasonFactory::new()->forYear(2026)->create();

        $client->request('GET', '/');

        self::assertSelectorTextContains('main', 'Es ist noch keine aktuelle Saison festgelegt.');
        self::assertSelectorTextSame('main ul li:first-child a', 'Saison 2026/27');
        self::assertSelectorExists('main a[href="/season/zh-2025-26"]');
        self::assertSelectorNotExists('main a[href="/admin/season"]', 'the admin link only for the TK');

        $client->loginUser(AppUserFactory::new()->tk()->create());
        $client->request('GET', '/');
        self::assertSelectorExists('main a[href="/admin/season"]');
    }

    #[Test]
    public function unknownPageReturnsNotFound(): void
    {
        $client = static::createClient();
        $client->request('GET', '/does-not-exist');

        self::assertResponseStatusCodeSame(404);
    }
}
