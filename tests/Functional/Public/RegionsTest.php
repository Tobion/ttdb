<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Entity\Player;
use App\Factory\ClubFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * Several regions (SPEC §2.9): Zürich and Bern, each with its current season and a club; a player switched from
 * the Zürich club (2026/27) to the Bern club (2027/28).
 */
#[ResetDatabase]
final class RegionsTest extends WebTestCase
{
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;
    private Player $player;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $bern = RegionFactory::createOne(['name' => 'Region Bern', 'shortName' => 'Bern', 'slug' => 'be']);
        $zurichPrevious = SeasonFactory::new()->forYear(2026)->create();
        SeasonFactory::new()->forYear(2027)->current()->create();
        $bernSeason = SeasonFactory::new(['region' => $bern])->forYear(2027)->current()->create();
        $muster = ClubFactory::createOne(['name' => 'TTC Muster', 'shortName' => 'Muster', 'slug' => 'muster']);
        $aare = ClubFactory::createOne([
            'region' => $bern,
            'name' => 'TTC Aare',
            'shortName' => 'Aare',
            'slug' => 'aare',
        ]);
        $this->player = PlayerFactory::createOne([
            'person' => PersonFactory::new(['firstName' => 'Erika', 'lastName' => 'Musterfrau']),
        ]);
        PlayerRegistrationFactory::createOne([
            'player' => $this->player,
            'season' => $zurichPrevious,
            'club' => $muster,
        ]);
        PlayerRegistrationFactory::createOne(['player' => $this->player, 'season' => $bernSeason, 'club' => $aare]);
    }

    #[Test]
    public function theStartPageListsTheCurrentSeasonOfEveryRegion(): void
    {
        $this->client->enableProfiler();
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextSame('#season-links-title-1', 'Saison BE 2027/28');
        self::assertSelectorTextSame('#season-links-title-2', 'Saison ZH 2027/28');
        self::assertSelectorExists('.season-links a[href="/season/be-2027-28"]');
        self::assertSelectorExists('.season-links a[href="/season/zh-2027-28"]');
        // Several current seasons: the navigation has no season of its own.
        self::assertSelectorTextNotContains('.site-nav', 'Meisterschaft');
    }

    #[Test]
    public function theRegionPageShowsItsSeasonsAndClubs(): void
    {
        $this->client->enableProfiler();
        $this->client->request('GET', '/region/be');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextSame('h1', 'Region Bern');
        self::assertSelectorExists('a.button[href="/season/be-2027-28"]');
        self::assertSelectorExists('.season-switcher a[href="/season/be-2027-28"]');
        self::assertSelectorExists('.club-list a[href="/club/aare"]');
        self::assertSelectorNotExists('a[href="/club/muster"]');
        self::assertSelectorNotExists('a[href="/season/zh-2026-27"]');

        $this->client->request('GET', '/region/xx');
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function theClubsAreGroupedByRegion(): void
    {
        $this->client->request('GET', '/clubs');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('main h2:nth-of-type(1)', 'Region Bern');
        self::assertSelectorExists('main h2 a[href="/region/be"]');
        self::assertSelectorTextSame('main h2:nth-of-type(2)', 'SFFS Tischtennis Region Zürich');
        self::assertSelectorExists('.club-list a[href="/club/aare"]');
        self::assertSelectorExists('.club-list a[href="/club/muster"]');
    }

    #[Test]
    public function aClubPageShowsOnlySeasonsOfItsRegion(): void
    {
        $this->client->request('GET', '/club/aare');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.breadcrumb a[href="/region/be"]', 'Region Bern');
        // The current season of the club's region, and only its seasons in the tabs.
        self::assertSelectorExists('.pills a[href="/club/aare?season=be-2027-28"][aria-current="page"]');
        self::assertSelectorNotExists('.pills a[href*="season=zh-"]');

        $this->client->request('GET', '/club/aare?season=zh-2027-28');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/club/aare/history');
        self::assertSelectorExists('.breadcrumb a[href="/region/be"]');
    }

    #[Test]
    public function aSeasonPageNamesItsRegionAndSwitchesOnlyWithinIt(): void
    {
        $this->client->request('GET', '/season/zh-2026-27');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Saison ZH 2026/27');
        self::assertAnySelectorTextContains('h2', 'Saisons in Zürich');
        self::assertSelectorExists('.season-switcher a[href="/season/zh-2027-28"]');
        self::assertSelectorNotExists('.season-switcher a[href="/season/be-2027-28"]');
        // The notice leads to the current season of the same region.
        self::assertSelectorExists('.season-notice a[href="/season/zh-2027-28"]');
        self::assertSelectorTextContains('.season-notice a', 'Zur aktuellen Saison ZH 2027/28');
    }

    #[Test]
    public function thePlayerPageShowsTheCurrentSeasonOfAnyRegion(): void
    {
        $this->client->request('GET', '/player/' . $this->player->id->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/club/aare?season=be-2027-28"]');
        self::assertSelectorTextContains('main', 'BE 2027/28');
        self::assertSelectorTextContains('main', 'ZH 2026/27');
    }

    #[Test]
    public function searchResultsNameTheRegionOfTheSeason(): void
    {
        $this->client->request('GET', '/search?q=erika');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Aare, BE 2027/28');
    }
}
