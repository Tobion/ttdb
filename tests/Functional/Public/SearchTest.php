<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Factory\ClubFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class SearchTest extends WebTestCase
{
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $season = SeasonFactory::new()->forYear(2027)->current()->create();
        $club = ClubFactory::createOne([
            'name' => 'TTC Muster Versicherungen',
            'shortName' => 'Muster',
            'slug' => 'muster',
        ]);
        PlayerRegistrationFactory::createOne([
            'season' => $season,
            'club' => $club,
            'player' => PlayerFactory::new(['person' => PersonFactory::new([
                'firstName' => 'Erika',
                'lastName' => 'Musterfrau',
            ])]),
        ]);
    }

    #[Test]
    public function navigationFormLeadsToTheResultsPage(): void
    {
        $this->client->request('GET', '/');
        self::assertSelectorExists('form.site-search[action="/search"] input[name="q"][role="combobox"]');

        $this->client->enableProfiler();
        $form = $this->client->getCrawler()->filter('form.site-search')->form(['q' => 'muster']);
        $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
        self::assertSelectorTextContains('main', 'Vereine');
        self::assertSelectorExists('main a[href="/club/muster"]');
        self::assertSelectorTextContains('main', 'Erika Musterfrau');
        self::assertSelectorTextContains('main', 'Muster, 2027/28');
        self::assertSelectorTextSame('main a[href^="/player/"] mark', 'Musterfrau');
        self::assertSelectorExists('#search-page-q[value="muster"]');
    }

    #[Test]
    public function resultsPageHintsAtShortAndUnmatchedQueries(): void
    {
        $this->client->request('GET', '/search?q=m');
        self::assertSelectorTextContains('main', 'Bitte mindestens 2 Zeichen eingeben.');

        $this->client->request('GET', '/search?q=xyz');
        self::assertSelectorTextContains('main', 'Keine Vereine oder Spieler gefunden für «xyz».');

        $this->client->request('GET', '/search');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('main .hint');
    }

    #[Test]
    public function suggestionsAreAnOptionList(): void
    {
        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', '/search/suggest?q=erika');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertStringContainsString(
            'public',
            (string) $this->client->getResponse()->headers->get('Cache-Control'),
        );
        self::assertSame('1 Treffer', $crawler->filter('[data-search-status]')->attr('data-search-status'));
        self::assertCount(2, $crawler->filter('[role="option"]'), 'the player and "Alle Resultate"');
        self::assertSelectorExists('[role="option"][href="/search?q=erika"]');

        $crawler = $this->client->request('GET', '/search/suggest?q=e');
        self::assertCount(0, $crawler->filter('[role="option"]'));
    }
}
