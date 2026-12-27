<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

#[ResetDatabase]
final class NavigationTest extends WebTestCase
{
    #[Test]
    public function noLinksToCompetitionsTheSeasonDoesNotHave(): void
    {
        $client = static::createClient();
        SeasonFactory::new()->forYear(2027)->current()->create();

        $client->request('GET', '/');

        self::assertSelectorTextNotContains('nav.site-nav', 'Meisterschaft');
        self::assertSelectorTextSame('.season-card:first-child h3 a[href="/season/zh-2027-28"]', 'Saisonübersicht');
        self::assertSelectorTextSame('.season-card:first-child a[href="/season/zh-2027-28/schedule"]', 'Spielplan');
        self::assertSelectorTextSame(
            '.season-card:first-child a[href="/region/zh"]',
            'Vereine und frühere Saisons in Region Zürich',
        );
        self::assertSelectorNotExists('nav.site-nav a[href$="/schedule"]', 'The schedule is linked from the home page');
        self::assertSelectorTextNotContains('nav.site-nav', 'Cup');
    }

    #[Test]
    public function theClubsLeadToTheRegionOfTheOnlyCurrentSeason(): void
    {
        $client = static::createClient();
        SeasonFactory::new()->forYear(2027)->current()->create();
        $bern = RegionFactory::createOne(['name' => 'Region Bern', 'shortName' => 'Bern', 'slug' => 'be']);
        SeasonFactory::new(['region' => $bern])->forYear(2026)->create();
        ClubFactory::createOne(['region' => $bern, 'name' => 'TTC Aare', 'slug' => 'aare']);

        $client->request('GET', '/');
        $client->clickLink('Vereine');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('nav.site-nav a[href="/region/zh"][aria-current="page"]', 'Vereine');

        // A region without a current season has no active clubs: all are listed, none as inactive.
        $client->request('GET', '/region/be');
        self::assertSelectorExists('.club-list a[href="/club/aare"]');
        self::assertSelectorNotExists('main details');
        self::assertSelectorNotExists('nav.site-nav [aria-current="page"]');
    }

    #[Test]
    public function homeLinksIntoTheCurrentSeasonAndTheNavigationToTheCup(): void
    {
        $client = static::createClient();
        $season = SeasonFactory::new()->forYear(2027)->current()->create();
        $league = CompetitionFactory::createOne(['season' => $season]);
        $group = MatchGroupFactory::createOne([
            'category' => CategoryFactory::new(['competition' => $league, 'name' => 'Kategorie A']),
            'name' => 'Gruppe A1',
        ]);
        $cup = CompetitionFactory::new()->cup()->create(['season' => $season]);
        $drawn = CategoryFactory::createOne(['competition' => $cup, 'name' => 'Kategorie A']);
        $drawn->publishBracket(new \DateTimeImmutable());
        save($drawn);
        CategoryFactory::createOne(['competition' => $cup, 'name' => 'Kategorie B', 'sort' => 2]);

        $client->request('GET', '/');

        $cupUrl = '/cup/' . $cup->id->toRfc4122();
        self::assertSelectorTextSame(sprintf('nav.site-nav a[href="%s"]', $cupUrl), 'Cup');
        self::assertSelectorTextSame(
            sprintf('.season-cards a[href="/group/%s"]', $group->id->toRfc4122()),
            'Kategorie A – Gruppe A1',
        );
        self::assertSelectorTextSame(
            sprintf('.season-cards a[href="%s#%s"]', $cupUrl, $drawn->id->toRfc4122()),
            'Kategorie A: Tableau',
        );
        self::assertSelectorTextContains('.season-cards', 'Kategorie B: Auslosung folgt');
        self::assertSelectorExists('.season-cards a[href="/season/zh-2027-28/schedule"]');

        $client->request('GET', $cupUrl);
        self::assertSelectorExists(sprintf('nav.site-nav a[href="%s"][aria-current="page"]', $cupUrl));
    }

    #[Test]
    public function accountMenuOfAPlayer(): void
    {
        $client = static::createClient();
        $person = PersonFactory::createOne(['firstName' => 'Erika', 'lastName' => '<b>Muster</b>']);
        $player = PlayerFactory::createOne(['person' => $person]);
        $client->loginUser(AppUserFactory::createOne(['person' => $person]));

        $client->request('GET', '/');

        // The account menu: first name as toggle, full name (escaped) and the player's profile inside
        self::assertSelectorTextSame('.site-account__toggle', 'Erika');
        self::assertSelectorTextSame('.account-menu__name', 'Erika <b>Muster</b>');
        self::assertSelectorNotExists('.account-menu b');
        self::assertSelectorExists(
            sprintf('.account-menu a[href="/player/%s"]', $player->id->toRfc4122()),
            'the current season (or the career if not active)',
        );
        self::assertSelectorExists('.account-menu button[type="submit"]');
        self::assertSelectorNotExists('.account-menu a[href="/club-admin"]', 'no club admin');
        self::assertSelectorNotExists('.account-menu a[href^="/admin"]');
    }

    #[Test]
    public function accountMenuOfTheTk(): void
    {
        $client = static::createClient();
        $client->loginUser(AppUserFactory::new()->tk()->create());

        $client->request('GET', '/');

        self::assertSelectorNotExists('.account-menu a[href^="/player/"]', 'no player profile');
        self::assertSelectorExists('.account-menu a[href="/admin"]');
        self::assertSelectorNotExists('.site-nav a[href="/admin"]', 'not in the main navigation');
    }

    #[Test]
    public function tablesAreOnlyHighlightedOnLeaguePagesAndTheTournamentHasItsOwnItem(): void
    {
        $client = static::createClient();
        $season = SeasonFactory::new()->forYear(2027)->current()->create();
        $league = CompetitionFactory::createOne(['season' => $season]);
        $tournament = CompetitionFactory::createOne([
            'season' => $season,
            'type' => \App\Domain\Competition\CompetitionType::Tournament,
            'name' => 'Ranglistenturnier',
        ]);

        $client->request('GET', '/season/zh-2027-28');
        self::assertSelectorNotExists('nav.site-nav [aria-current="page"]');

        $client->request('GET', '/league/' . $league->id->toRfc4122());
        self::assertSelectorTextSame('nav.site-nav [aria-current="page"]', 'Meisterschaft');

        $client->request('GET', '/tournament/' . $tournament->id->toRfc4122());
        self::assertSelectorTextSame('nav.site-nav [aria-current="page"]', 'RLT');
        self::assertSelectorExists(sprintf('nav.site-nav a[href="/tournament/%s"]', $tournament->id->toRfc4122()));
    }
}
