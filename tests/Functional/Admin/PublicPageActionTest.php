<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PlayerFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

/**
 * The admin lists of players, clubs, teams and groups link to the public pages (in a new tab); the names of
 * accounts and players to their person in the admin.
 */
final class PublicPageActionTest extends WebTestCase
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
    public function playerAndClub(): void
    {
        $player = PlayerFactory::createOne();
        ClubFactory::createOne(['slug' => 'muster']);

        $this->client->request('GET', '/admin/player');
        self::assertSelectorExists(sprintf(
            'a.action-publicPage[href="/player/%s"][target="_blank"]',
            $player->id->toRfc4122(),
        ));

        $this->client->request('GET', sprintf('/admin/player/%s', $player->id->toRfc4122()));
        self::assertSelectorExists(sprintf('a.action-publicPage[href="/player/%s"]', $player->id->toRfc4122()));

        $this->client->request('GET', '/admin/club');
        self::assertSelectorExists('a.action-publicPage[href="/club/muster"]');
    }

    #[Test]
    public function onlyLeagueTeamsHaveAPublicPage(): void
    {
        $season = SeasonFactory::new()->forYear(2027)->current()->create();
        $league = TeamFactory::createOne([
            'competition' => CompetitionFactory::new(['season' => $season]),
            'slug' => 'muster-1',
        ]);
        $cup = TeamFactory::createOne([
            'competition' => CompetitionFactory::new(['season' => $season])->cup(),
            'slug' => 'muster-cup-1',
        ]);
        // Assigned, so both are in the regular list (with its actions).
        $category = CategoryFactory::createOne(['competition' => $league->competition]);
        $league->assignTo($category, MatchGroupFactory::createOne(['category' => $category]));
        $cup->assignTo(CategoryFactory::createOne(['competition' => $cup->competition]), null);
        save($league);
        save($cup);

        $this->client->request('GET', '/admin/team');

        self::assertSelectorExists(sprintf(
            'tr[data-id="%s"] a.action-publicPage[href="/season/zh-2027-28/team/muster-1"]',
            $league->id->toRfc4122(),
        ));
        self::assertSelectorNotExists(sprintf('tr[data-id="%s"] a.action-publicPage', $cup->id->toRfc4122()));
    }

    #[Test]
    public function matchGroup(): void
    {
        $group = MatchGroupFactory::createOne();

        $this->client->request('GET', '/admin/match-group');

        self::assertSelectorExists(sprintf(
            'tr[data-id="%s"] a.action-publicPage[href="/group/%s"][target="_blank"]',
            $group->id->toRfc4122(),
            $group->id->toRfc4122(),
        ));
    }

    #[Test]
    public function namesOfAccountsAndPlayersLinkToTheirPerson(): void
    {
        $account = AppUserFactory::createOne();
        $player = PlayerFactory::createOne();

        $this->client->request('GET', '/admin/app-user');
        self::assertSelectorExists(sprintf(
            'tr[data-id="%s"] a:not([class*=action])[href$="/admin/person/%s"]',
            $account->id->toRfc4122(),
            $account->person->id->toRfc4122(),
        ));

        $this->client->request('GET', '/admin/player');
        self::assertSelectorExists(sprintf(
            'tr[data-id="%s"] a:not([class*=action])[href$="/admin/person/%s"]',
            $player->id->toRfc4122(),
            $player->person->id->toRfc4122(),
        ));

        $this->client->request('GET', sprintf('/admin/player/%s', $player->id->toRfc4122()));
        self::assertSelectorExists(sprintf(
            'a:not([class*=action])[href$="/admin/person/%s"]',
            $player->person->id->toRfc4122(),
        ));
    }
}
