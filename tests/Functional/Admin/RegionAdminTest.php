<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Club;
use App\Entity\Region;
use App\Entity\Season;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The TK manages the regions and puts seasons and clubs into them (SPEC §2.9).
 */
final class RegionAdminTest extends WebTestCase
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
    public function createsARegion(): void
    {
        $this->client->request('GET', '/admin/region/new');
        $this->client->submitForm('Speichern', [
            'region[name]' => 'Region Bern',
            'region[shortName]' => 'Bern',
            'region[slug]' => 'Bern',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Das Kürzel besteht aus 2–20 Kleinbuchstaben');

        $this->client->submitForm('Speichern', ['region[slug]' => 'zh']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Dieses Kürzel ist bereits vergeben.');

        $this->client->submitForm('Speichern', ['region[slug]' => 'be']);
        self::assertResponseRedirects();
        $region = RegionFactory::repository()->findOneBy(['slug' => 'be']);
        self::assertInstanceOf(Region::class, $region);
        self::assertSame('Region Bern', $region->name);

        // The slug is part of the season slugs: not editable.
        $this->client->request('GET', sprintf('/admin/region/%s/edit', $region->id->toRfc4122()));
        self::assertSelectorExists('input[name="region[slug]"][disabled]');
    }

    #[Test]
    public function seasonAndClubListsShowTheRegionByName(): void
    {
        $region = RegionFactory::zurich();
        SeasonFactory::new()->forYear(2027)->create();
        ClubFactory::createOne();

        foreach (['/admin/season', '/admin/club'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('table tbody', 'Zürich');
            self::assertSelectorTextNotContains('table tbody', $region->id->toRfc4122());

            $this->client->request('GET', $url . '/render-filters?filters[region][comparison]=%3D');
            self::assertSelectorTextContains('select[name="filters[region][value]"]', 'SFFS Tischtennis Region Zürich');
        }
    }

    #[Test]
    public function competitionsOfSeveralRegionsAreDistinguishable(): void
    {
        $bern = RegionFactory::createOne(['slug' => 'be']);
        CompetitionFactory::createOne(['season' => SeasonFactory::new()->forYear(2027)]);
        CompetitionFactory::createOne(['season' => SeasonFactory::new(['region' => $bern])->forYear(2027)]);

        // Choice lists and filters: "Mannschaftsmeisterschaft ZH 2027/28" next to "… BE 2027/28".
        $this->client->request('GET', '/admin/category/new');
        self::assertSelectorTextContains('select[name="category[competition]"]', 'Mannschaftsmeisterschaft ZH 2027/28');
        self::assertSelectorTextContains('select[name="category[competition]"]', 'Mannschaftsmeisterschaft BE 2027/28');

        $this->client->request('GET', '/admin/team/render-filters?filters[competition][comparison]=%3D');
        self::assertSelectorTextContains(
            'select[name="filters[competition][value]"]',
            'Mannschaftsmeisterschaft BE 2027/28',
        );
    }

    #[Test]
    public function seasonsAndClubsAreCreatedInARegion(): void
    {
        SeasonFactory::new()->forYear(2027)->current()->create();
        $bern = RegionFactory::createOne(['name' => 'Region Bern', 'shortName' => 'Bern', 'slug' => 'be']);

        // Several regions: none preselected.
        $this->client->request('GET', '/admin/season/new');
        self::assertSelectorNotExists('select[name="season[region]"] option[selected]');
        $this->client->submitForm('Speichern', [
            'season[region]' => $bern->id->toRfc4122(),
            'season[startYear]' => '2027',
            'season[startsOn]' => '2027-08-15',
            'season[endsOn]' => '2028-05-31',
        ]);
        self::assertResponseRedirects();
        $season = SeasonFactory::repository()->findOneBy(['slug' => 'be-2027-28']);
        self::assertInstanceOf(Season::class, $season);
        self::assertSame($bern->id->toRfc4122(), $season->region->id->toRfc4122());

        $this->client->request('GET', '/admin/club/new');
        $this->client->submitForm('Speichern', [
            'club[region]' => $bern->id->toRfc4122(),
            'club[name]' => 'TTC Aare',
            'club[shortName]' => 'Aare',
        ]);
        self::assertResponseRedirects();
        $club = ClubFactory::repository()->findOneBy(['name' => 'TTC Aare']);
        self::assertInstanceOf(Club::class, $club);
        self::assertSame('be', $club->region->slug);
    }
}
