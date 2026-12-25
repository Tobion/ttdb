<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The public help: overview linked in the footer, the guides from docs/ readable without logging in.
 */
#[ResetDatabase]
final class HelpPagesTest extends WebTestCase
{
    use NoMissingTranslationsTrait;

    #[Test]
    public function footerLinksToTheOverviewWithTheGuidesAndTheSourceCode(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');
        $client->enableProfiler();
        $crawler = $client->click($crawler->filter('.site-footer')->selectLink('Hilfe')->link());

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($client);
        self::assertSelectorTextSame('h1', 'Hilfe');
        self::assertSelectorExists('.site-footer a[aria-current="page"][href="/help"]');
        self::assertSelectorExists('.guide a[href="https://github.com/Tobion/ttdb"]');
        self::assertSelectorTextContains('.guide', 'click-tt');

        // docs/hilfe.md links the guides as files and app pages on the production site (so it works on GitHub)
        foreach ([
            '/help/results',
            '/help/club-admin',
            '/help/tk',
            '/help/calendar',
            '/help/elo',
            '/players',
        ] as $href) {
            self::assertCount(1, $crawler->filter(sprintf('.guide a[href="%s"]', $href)), $href);
        }

        $client->click($crawler->filter('.guide')->selectLink('Resultate erfassen')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Resultate erfassen');
        self::assertSelectorExists('.guide a[href="/privacy"]');
    }

    #[Test]
    #[DataProvider('guides')]
    public function guidesAreReadableWithoutLoggingIn(string $path, string $title, string $text): void
    {
        $client = static::createClient();
        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', $title);
        self::assertSelectorTextContains('.guide', $text);
        self::assertSelectorExists('main a[href="/help"]');
    }

    #[Test]
    public function tableOfContentsLinksToTheSections(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/help/tk');

        $toc = $crawler->filter('nav.document__toc');
        self::assertSame('Auf dieser Seite', $toc->filter('h2')->text());
        $link = $toc->selectLink('6. Cup');
        self::assertSame('#6-cup', $link->attr('href'));
        self::assertSelectorTextSame('.guide h2#6-cup', '6. Cup');
        self::assertCount(0, $toc->filter('a[href="#elo-wert-und-klassierungen"]'), 'only ## headings');
    }

    #[Test]
    public function eloPageHasATableOfContents(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/help/elo');

        self::assertResponseIsSuccessful();
        self::assertSame('#startwert', $crawler->filter('.document__toc')->selectLink('Startwert')->attr('href'));
        self::assertSelectorTextSame('.prose h2#startwert', 'Startwert');
    }

    #[Test]
    public function screenshotsAreServedAsAssets(): void
    {
        $client = static::createClient();
        $client->request('GET', '/help/club-admin');

        self::assertSelectorExists('.guide img[src^="/assets/guide/club-overview-"][alt]');
        self::assertSelectorExists('.guide a[href="/help/results"]', 'link to another guide');
        self::assertSelectorExists('.guide a[href="/help/calendar"]', 'link to another guide');

        $client->request('GET', '/help/results');
        self::assertSelectorExists('.guide img[src^="/assets/guide/match-report-"][alt]');
        self::assertSelectorExists('.guide img[src^="/assets/guide/match-dates-"][alt]');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function guides(): iterable
    {
        yield 'results' => [
            '/help/results',
            'Resultate erfassen – Anleitung für Captains und Spieler',
            'Inzwischen von jemand anderem geändert',
        ];
        yield 'club admin' => ['/help/club-admin', 'Anleitung für Club-Admins', 'Spieler aus Vorsaison übernehmen'];
        yield 'tk' => ['/help/tk', 'Anleitung für die Technische Kommission (TK)', 'Als aktuelle Saison setzen'];
        yield 'calendar' => ['/help/calendar', 'Kalender abonnieren', 'Aus dem Internet abonnieren'];
    }

    #[Test]
    public function unknownGuidesDoNotExist(): void
    {
        $client = static::createClient();
        $client->request('GET', '/help/operations');

        self::assertResponseStatusCodeSame(404);
    }
}
