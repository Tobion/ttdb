<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

final class NavigationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function standingsLinkToTheSeasonWhileItHasNoLeague(): void
    {
        $client = static::createClient();
        SeasonFactory::new()->forYear(2027)->current()->create();

        $client->request('GET', '/');

        self::assertSelectorTextSame('nav a[href="/season/2027-28"]', 'Meisterschaft');
        self::assertSelectorNotExists('nav.site-nav a[href$="/schedule"]', 'The schedule is linked from the home page');
        self::assertSelectorTextNotContains('nav.site-nav', 'Cup');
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
        self::assertSelectorExists('.season-cards a[href="/season/2027-28/schedule"]');

        $client->request('GET', $cupUrl);
        self::assertSelectorExists(sprintf('nav.site-nav a[href="%s"][aria-current="page"]', $cupUrl));
    }

    #[Test]
    public function accountNameLinksToThePlayerPage(): void
    {
        $client = static::createClient();
        $person = PersonFactory::createOne(['firstName' => 'Erika', 'lastName' => '<b>Muster</b>']);
        $player = PlayerFactory::createOne(['person' => $person]);
        $client->loginUser(AppUserFactory::createOne(['person' => $person]));

        $client->request('GET', '/');

        self::assertSelectorTextSame('.site-account__name', 'Angemeldet als Erika <b>Muster</b>');
        self::assertSelectorExists(sprintf('.site-account__name a[href="/player/%s"]', $player->id->toRfc4122()));
        self::assertSelectorNotExists('.site-account__name b');
    }

    #[Test]
    public function accountNameOfANonPlayerIsNoLink(): void
    {
        $client = static::createClient();
        $client->loginUser(AppUserFactory::new()->tk()->create());

        $client->request('GET', '/');

        self::assertSelectorTextContains('.site-account__name', 'Angemeldet als');
        self::assertSelectorNotExists('.site-account__name a');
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

        $client->request('GET', '/season/2027-28');
        self::assertSelectorNotExists('nav.site-nav [aria-current="page"]');

        $client->request('GET', '/league/' . $league->id->toRfc4122());
        self::assertSelectorTextSame('nav.site-nav [aria-current="page"]', 'Meisterschaft');

        $client->request('GET', '/tournament/' . $tournament->id->toRfc4122());
        self::assertSelectorTextSame('nav.site-nav [aria-current="page"]', 'RLT');
        self::assertSelectorExists(sprintf('nav.site-nav a[href="/tournament/%s"]', $tournament->id->toRfc4122()));
    }
}
