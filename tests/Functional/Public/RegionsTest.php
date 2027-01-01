<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Entity\Player;
use App\Entity\Season;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\repository;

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
        // Several current seasons: a menu per region instead of the competitions of a single season.
        self::assertSame(['Bern', 'Zürich'], $this->texts('.region-menu__toggle'));
        self::assertSame(['Saison 2027/28', 'Vereine'], $this->texts('#region-menu-be a'));
        self::assertSelectorExists('#region-menu-be a[href="/season/be-2027-28"]');
        self::assertSelectorExists('#region-menu-zh a[href="/season/zh-2027-28"]');
        self::assertSelectorNotExists('.site-nav [aria-current]');
        self::assertSelectorTextNotContains('.site-nav', 'Meisterschaft');
    }

    #[Test]
    public function theRegionMenusListTheCompetitions(): void
    {
        $bern = repository(Season::class)->findOneBy(['slug' => 'be-2027-28']);
        $zurich = repository(Season::class)->findOneBy(['slug' => 'zh-2027-28']);
        $league = CompetitionFactory::createOne(['season' => $bern]);
        CompetitionFactory::createOne([
            'season' => $bern,
            'name' => 'Seniorenmeisterschaft',
            'shortName' => 'Senioren',
        ]);
        CompetitionFactory::new()->cup()->create(['season' => $zurich, 'name' => 'Mannschaftscup']);

        $this->client->request('GET', '/league/' . $league->id->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSame(['Saison 2027/28', 'Meisterschaft', 'Senioren', 'Vereine'], $this->texts('#region-menu-be a'));
        // The short names, the full ones as tooltip.
        self::assertSame(['Saison 2027/28', 'Cup', 'Vereine'], $this->texts('#region-menu-zh a'));
        self::assertSelectorExists('#region-menu-be a[title="Seniorenmeisterschaft"]');
        self::assertSame(['Bern'], $this->texts('.region-menu__toggle[aria-current="true"]'));
        self::assertSame(['Meisterschaft'], $this->texts('.region-menu a[aria-current="page"]'));
    }

    #[Test]
    public function theMenuOfThePagesRegionShowsThePagesSeason(): void
    {
        $previous = repository(Season::class)->findOneBy(['slug' => 'zh-2026-27']);
        $league = CompetitionFactory::createOne(['season' => $previous, 'name' => 'Meisterschaft']);

        foreach (['/season/zh-2026-27', '/league/' . $league->id->toRfc4122()] as $url) {
            $this->client->request('GET', $url);

            self::assertSame(['Saison 2027/28', 'Vereine'], $this->texts('#region-menu-be a'), $url);
            self::assertSame(['Saison 2026/27', 'Meisterschaft', 'Vereine'], $this->texts('#region-menu-zh a'), $url);
            self::assertSame(['Zürich'], $this->texts('.region-menu__toggle[aria-current="true"]'), $url);
        }
    }

    /**
     * @return list<string>
     */
    private function texts(string $selector): array
    {
        return array_values($this->client
            ->getCrawler()
            ->filter($selector)
            ->each(static fn(Crawler $node): string => $node->text()));
    }

    #[Test]
    public function theRegionPageShowsItsSeasonsAndClubs(): void
    {
        $this->client->enableProfiler();
        $this->client->request('GET', '/region/be');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextSame('h1', 'Region Bern');
        self::assertSelectorExists('.page-bar .season-notice a[href="/season/be-2027-28"]');
        self::assertSame(['Vereine', 'Saisons'], $this->texts('main h2'));
        self::assertSelectorExists('.season-switcher a[href="/season/be-2027-28"]');
        self::assertSelectorExists('.club-list a[href="/club/aare"]');
        self::assertSelectorNotExists('a[href="/club/muster"]');
        self::assertSelectorNotExists('a[href="/season/zh-2026-27"]');

        $this->client->request('GET', '/region/xx');
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function theRegionPageListsTheClubsOfTheCurrentSeasonAndTheOthersCollapsed(): void
    {
        $zurich = repository(Season::class)->findOneBy(['slug' => 'zh-2027-28']);
        // "Muster" was only registered in the previous season.
        $withPlayer = ClubFactory::createOne(['name' => 'TTC Spieler', 'slug' => 'spieler']);
        PlayerRegistrationFactory::createOne(['season' => $zurich, 'club' => $withPlayer]);
        $withTeam = ClubFactory::createOne(['name' => 'TTC Team', 'slug' => 'team']);
        TeamFactory::createOne([
            'competition' => CompetitionFactory::createOne(['season' => $zurich]),
            'club' => $withTeam,
        ]);

        $this->client->enableProfiler();
        $this->client->request('GET', '/region/zh');
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSame(['TTC Spieler', 'TTC Team'], $this->texts('main > .club-list a'));
        self::assertSelectorTextSame('details.inactive-clubs:not([open]) summary', 'Inaktive Vereine (1)');
        self::assertSame(['TTC Muster'], $this->texts('.inactive-clubs a'));

        // All clubs of Bern are active.
        $this->client->request('GET', '/region/be');
        self::assertSelectorNotExists('.inactive-clubs');
    }

    #[Test]
    public function aRegionWithoutActiveClubsSaysSo(): void
    {
        $this->client->enableProfiler();
        $this->client->request('GET', '/region/zh');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorNotExists('main > .club-list');
        self::assertSelectorTextContains('main', 'noch keine Vereine gemeldet');
        self::assertSelectorExists('.inactive-clubs a[href="/club/muster"]');
    }

    #[Test]
    public function theClubsAreInTheMenuOfTheirRegion(): void
    {
        foreach (['/region/be', '/club/aare', '/club/aare/history'] as $url) {
            $this->client->request('GET', $url);

            self::assertSelectorNotExists('.site-nav > ul > li > a[href^="/region/"]', $url);
            self::assertSelectorExists('#region-menu-zh a[href="/region/zh"]:not([aria-current])', $url);
            self::assertSelectorExists('#region-menu-be a[href="/region/be"][aria-current="page"]', $url);
            self::assertSame(['Bern'], $this->texts('.region-menu__toggle[aria-current="true"]'), $url);
        }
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
        self::assertSelectorTextSame('nav.breadcrumb a[href="/region/zh"]', 'SFFS Tischtennis Region Zürich');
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
