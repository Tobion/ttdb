<?php

declare(strict_types=1);

namespace App\Tests\Functional\ClubAdmin;

use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class ClubAdminAccessTest extends WebTestCase
{
    #[Test]
    public function clubAdminIsSentToOwnClubAndSeesNavigation(): void
    {
        $client = static::createClient();
        SeasonFactory::new()->current()->create();
        $club = ClubFactory::createOne(['slug' => 'muster']);
        $client->loginUser(AppUserFactory::new()->adminOf($club)->create());

        $client->request('GET', '/');
        self::assertSelectorTextContains('.account-menu', 'Vereinsverwaltung');
        $client->request('GET', '/club-admin');
        self::assertResponseRedirects('/club-admin/muster');
        $client->followRedirect();
        self::assertSelectorTextContains('h1', $club->name);
    }

    #[Test]
    public function adminOfSeveralClubsChoosesAClubAndFindsTheGuide(): void
    {
        $client = static::createClient();
        SeasonFactory::new()->current()->create();
        $first = ClubFactory::createOne(['name' => 'Aaa Club', 'slug' => 'aaa']);
        $second = ClubFactory::createOne(['name' => 'Bbb Club', 'slug' => 'bbb']);
        $client->loginUser(AppUserFactory::new()->adminOf($first)->adminOf($second)->create());

        $crawler = $client->request('GET', '/club-admin');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('main ul a'));
        $client->click(
            $crawler
                ->filter('main .hint')
                ->selectLink('Anleitung für Club-Admins – Anmelden, Spieler, Mannschaften, Turniere, Spiellokale')
                ->link(),
        );
        self::assertResponseIsSuccessful();
        self::assertSame('/help/club-admin', $client->getRequest()->getPathInfo());
        self::assertSelectorTextSame('h1', 'Anleitung für Club-Admins');
    }

    #[Test]
    public function clubAdminCannotManageOtherClubs(): void
    {
        $client = static::createClient();
        SeasonFactory::new()->current()->create();
        ClubFactory::createOne(['slug' => 'andere']);
        $client->loginUser(AppUserFactory::new()->adminOf(ClubFactory::createOne())->create());

        foreach ([
            '/club-admin/andere',
            '/club-admin/andere/players',
            '/club-admin/andere/players/new',
            '/club-admin/andere/venues/new',
            '/club-admin/andere/help',
        ] as $url) {
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    #[Test]
    public function tkCanManageEveryClub(): void
    {
        $client = static::createClient();
        SeasonFactory::new()->current()->create();
        ClubFactory::createOne(['slug' => 'muster']);
        $client->loginUser(AppUserFactory::new()->tk()->create());

        $client->request('GET', '/club-admin/muster/players');

        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function otherUsersAreDenied(): void
    {
        $client = static::createClient();

        $client->request('GET', '/club-admin');
        self::assertResponseRedirects('/login');

        $client->loginUser(AppUserFactory::createOne());
        $client->request('GET', '/club-admin');
        self::assertResponseStatusCodeSame(403);
    }
}
