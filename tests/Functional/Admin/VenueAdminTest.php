<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Venue\Weekday;
use App\Entity\Venue;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

final class VenueAdminTest extends WebTestCase
{
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
    }

    #[Test]
    public function listsTheVenuesOfAllClubs(): void
    {
        VenueFactory::createOne(['club' => ClubFactory::new(['shortName' => 'Alpha']), 'name' => 'Halle Alpha']);
        VenueFactory::createOne([
            'club' => ClubFactory::new(['shortName' => 'Beta', 'slug' => 'beta']),
            'name' => 'Halle Beta',
        ]);

        $this->client->enableProfiler();
        $this->client->request('GET', '/admin/venue');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorCount(2, 'tbody tr[data-id]');
        self::assertSelectorTextContains('tbody', 'Halle Alpha');
        self::assertSelectorTextContains('tbody', 'Beta');
        self::assertSelectorExists('a.action-publicPage[href^="/club/beta#venue-"]');
    }

    #[Test]
    public function createsAndEditsAVenueOfAClub(): void
    {
        $club = ClubFactory::createOne(['name' => 'TTC Muster']);

        $this->client->enableProfiler();
        $this->client->request('GET', '/admin/venue/new');
        self::assertNoMissingTranslations($this->client);
        $this->client->submitForm('Speichern', [
            'venue_admin[club]' => $club->id->toRfc4122(),
            'venue_admin[venue][name]' => 'Turnhalle Muster',
            'venue_admin[venue][address][street]' => 'Hallenweg 1',
            'venue_admin[venue][address][zip]' => '8000',
            'venue_admin[venue][address][city]' => 'Zürich',
            'venue_admin[venue][weekday]' => Weekday::Thursday->value,
            'venue_admin[venue][defaultStartTime]' => '19:30',
            'venue_admin[venue][maxParallelMatches]' => '2',
        ]);

        self::assertResponseRedirects();
        $venue = repository(Venue::class)->findOneBy(['name' => 'Turnhalle Muster']);
        self::assertInstanceOf(Venue::class, $venue);
        self::assertTrue($club->id->equals($venue->club->id));
        self::assertSame('turnhalle-muster', $venue->slug);
        self::assertSame([Weekday::Thursday, '19:30', 2], [
            $venue->weekday,
            $venue->defaultStartTime->format('H:i'),
            $venue->maxParallelMatches,
        ]);

        $crawler = $this->client->request('GET', sprintf('/admin/venue/%s/edit', $venue->id->toRfc4122()));
        self::assertNotNull(
            $crawler->filter('select[name="venue_admin[club]"]')->attr('disabled'),
            'The club is fixed',
        );
        $this->client->submitForm('Speichern', [
            'venue_admin[venue][opensAt]' => '19:00',
            'venue_admin[venue][closesAt]' => '22:00',
            'venue_admin[venue][active]' => false,
        ]);

        self::assertResponseRedirects();
        $venue = refresh($venue);
        self::assertFalse($venue->active);
        self::assertSame('22:00', $venue->closesAt?->format('H:i'));
    }

    #[Test]
    public function validatesLikeTheClubAdmin(): void
    {
        $this->client->request('GET', '/admin/venue/new');
        $this->client->submitForm('Speichern', [
            'venue_admin[venue][name]' => 'Halle',
            'venue_admin[venue][opensAt]' => '22:00',
            'venue_admin[venue][closesAt]' => '19:00',
        ]);

        self::assertResponseStatusCodeSame(422);
        $errors = implode(' | ', $this->client
            ->getCrawler()
            ->filter('.invalid-feedback')
            ->each(static fn(Crawler $error): string => $error->text()));
        self::assertStringContainsString('Dieser Wert sollte nicht null sein.', $errors, 'No club chosen');
        self::assertStringContainsString('Die Halle muss nach der Öffnung schliessen.', $errors);
        self::assertSame(0, repository(Venue::class)->count());
    }
}
