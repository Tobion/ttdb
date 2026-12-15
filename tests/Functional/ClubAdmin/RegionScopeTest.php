<?php

declare(strict_types=1);

namespace App\Tests\Functional\ClubAdmin;

use App\Entity\Competition;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Club admins work in the seasons of their club's region only (SPEC §2.9).
 */
final class RegionScopeTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private Competition $bernLeague;
    private Competition $bernTournament;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-07-15 10:00');
        $this->client = static::createClient();
        SeasonFactory::new()->forYear(2027)->current()->create();
        $bern = RegionFactory::createOne(['slug' => 'be']);
        $bernSeason = SeasonFactory::new(['region' => $bern])->forYear(2027)->current()->create();
        $this->bernLeague = CompetitionFactory::createOne(['season' => $bernSeason]);
        $this->bernTournament = CompetitionFactory::new()->tournament()->create(['season' => $bernSeason]);
        $club = ClubFactory::createOne(['slug' => 'muster']);
        $this->client->loginUser(AppUserFactory::new()->adminOf($club)->create());
    }

    #[Test]
    public function theSeasonSelectionOffersOnlySeasonsOfTheClubsRegion(): void
    {
        $this->client->request('GET', '/club-admin/muster');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select#season option[value="zh-2027-28"][selected]');
        self::assertSelectorNotExists('select#season option[value="be-2027-28"]');

        $this->client->request('GET', '/club-admin/muster/players?season=be-2027-28');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/club-admin/muster/teams?season=be-2027-28');
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function aRegionWithOldSeasonsOnlyShowsTheNewestReadOnly(): void
    {
        // E.g. Bern after the import: no current season, none open for registration.
        $old = RegionFactory::createOne(['slug' => 'alt']);
        SeasonFactory::new(['region' => $old])->forYear(2020)->create();
        SeasonFactory::new(['region' => $old])->forYear(2021)->create();
        $club = ClubFactory::createOne(['region' => $old, 'slug' => 'alt-club']);
        $this->client->loginUser(AppUserFactory::new()->adminOf($club)->create());

        foreach (['', '/players', '/teams', '/tournaments'] as $page) {
            $this->client->request('GET', '/club-admin/alt-club' . $page);
            self::assertResponseIsSuccessful($page);
        }

        self::assertSelectorExists('select#season option[value="alt-2021-22"][selected]');
        $this->client->request('GET', '/club-admin/alt-club/players');
        self::assertSelectorNotExists('main a[href*="/players/new"]');
        self::assertSelectorNotExists('main a[href*="/players/register"]');
        self::assertSelectorNotExists('main a[href*="/players/carry-over"]');
        $this->client->request('GET', '/club-admin/alt-club/teams');
        self::assertSelectorNotExists('main a[href*="/teams/new/"]');
    }

    #[Test]
    public function noTeamsOrTournamentEntriesInAnotherRegion(): void
    {
        $this->client->request('GET', '/club-admin/muster/teams/new/' . $this->bernLeague->id->toRfc4122());
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', sprintf(
            '/club-admin/muster/tournaments/%s/register',
            $this->bernTournament->id->toRfc4122(),
        ));
        self::assertResponseStatusCodeSame(404);
    }
}
