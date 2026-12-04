<?php

declare(strict_types=1);

namespace App\Tests\Functional\ClubAdmin;

use App\Domain\Venue\Weekday;
use App\Entity\Venue;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\VenueFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

final class VenueTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function createsAndEditsVenue(): void
    {
        $client = static::createClient();
        $club = ClubFactory::createOne(['slug' => 'muster']);
        $client->loginUser(AppUserFactory::new()->adminOf($club)->create());

        $client->request('GET', '/club-admin/muster/venues/new');
        $client->submitForm('Speichern', [
            'venue[name]' => 'Schulanlage Buhn',
            'venue[address][street]' => 'Buhnrain 1',
            'venue[address][zip]' => '8052',
            'venue[address][city]' => 'Zürich',
            'venue[weekday]' => 'tuesday',
            'venue[defaultStartTime]' => '19:45',
            'venue[maxParallelMatches]' => '2',
        ]);

        self::assertResponseRedirects('/club-admin/muster/venues');
        $venue = VenueFactory::repository()->findOneBy(['club' => $club]);
        self::assertInstanceOf(Venue::class, $venue);
        self::assertSame('schulanlage-buhn', $venue->slug);
        self::assertSame(Weekday::Tuesday, $venue->weekday);
        self::assertSame('19:45', $venue->defaultStartTime->format('H:i'));
        self::assertSame(2, $venue->maxParallelMatches);
        self::assertSame('Zürich', $venue->address->city);

        $client->followRedirect();
        self::assertSelectorTextContains('table', 'Dienstag');

        $client->request('GET', '/club-admin/muster/venues/schulanlage-buhn/edit');
        $client->submitForm('Speichern', ['venue[active]' => false]);
        self::assertResponseRedirects();
        self::assertFalse(refresh($venue)->active);
    }

    #[Test]
    public function validatesHallTimes(): void
    {
        $client = static::createClient();
        $club = ClubFactory::createOne(['slug' => 'muster']);
        $client->loginUser(AppUserFactory::new()->adminOf($club)->create());

        $client->request('GET', '/club-admin/muster/venues/new');
        $client->submitForm('Speichern', [
            'venue[name]' => 'Halle',
            'venue[weekday]' => 'monday',
            'venue[opensAt]' => '22:00',
            'venue[closesAt]' => '19:00',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Die Halle muss nach der Öffnung schliessen.');
    }

    #[Test]
    public function venuesOfOtherClubsAreNotFound(): void
    {
        $client = static::createClient();
        $club = ClubFactory::createOne(['slug' => 'muster']);
        VenueFactory::createOne(['slug' => 'fremd']);
        $client->loginUser(AppUserFactory::new()->adminOf($club)->create());

        $client->request('GET', '/club-admin/muster/venues/fremd/edit');

        self::assertResponseStatusCodeSame(404);
    }
}
