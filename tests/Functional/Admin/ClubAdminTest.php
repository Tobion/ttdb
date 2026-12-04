<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Club;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

final class ClubAdminTest extends WebTestCase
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
    public function createsClubsWithUniqueSlugs(): void
    {
        $this->createClub(8, 'TT Züri Nord', 'Züri Nord');
        $this->createClub(9, 'TTC Züri Nord Senioren', 'Züri Nord');

        self::assertSame('zueri-nord', $this->club(8)->slug);
        self::assertSame('zueri-nord-2', $this->club(9)->slug);
    }

    #[Test]
    public function rejectsDuplicateNumber(): void
    {
        ClubFactory::createOne(['number' => 27]);

        $this->createClub(27, 'TTC Muster', 'Muster');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Diese Vereinsnummer ist bereits vergeben.');
    }

    #[Test]
    public function renamesClubButKeepsNumberAndSlug(): void
    {
        $club = ClubFactory::createOne(['number' => 27, 'slug' => 'muster']);

        $this->client->request('GET', sprintf('/admin/club/%s/edit', $club->id));
        $this->client->submitForm('Speichern', ['club[name]' => 'TTC Neu', 'club[shortName]' => 'Neu']);

        self::assertResponseRedirects();
        $club = refresh($club);
        self::assertSame('TTC Neu', $club->name);
        self::assertSame('muster', $club->slug);
        self::assertSame(27, $club->number);
    }

    private function createClub(int $number, string $name, string $shortName): void
    {
        $this->client->request('GET', '/admin/club/new');
        $this->client->submitForm('Speichern', [
            'club[number]' => (string) $number,
            'club[name]' => $name,
            'club[shortName]' => $shortName,
        ]);
    }

    private function club(int $number): Club
    {
        $club = ClubFactory::repository()->findOneBy(['number' => $number]);
        self::assertInstanceOf(Club::class, $club);

        return $club;
    }
}
