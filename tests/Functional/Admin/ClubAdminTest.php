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
        $this->createClub('TT Züri Nord', 'Züri Nord');
        $this->createClub('TTC Züri Nord Senioren', 'Züri Nord');

        self::assertSame('zueri-nord', $this->club('TT Züri Nord')->slug);
        self::assertSame('zueri-nord-2', $this->club('TTC Züri Nord Senioren')->slug);
        self::assertNull($this->club('TT Züri Nord')->legacyId, 'The legacy id is optional');
    }

    #[Test]
    public function legacyIdIsUnique(): void
    {
        $this->createClub('TTC Alt', 'Alt', legacyId: 27);
        self::assertSame(27, $this->club('TTC Alt')->legacyId);

        $this->createClub('TTC Muster', 'Muster', legacyId: 27);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Diese Legacy-ID ist bereits einem anderen Verein zugeordnet.');
    }

    #[Test]
    public function renamesClubAndChangesLegacyIdButKeepsSlug(): void
    {
        $club = ClubFactory::createOne(['slug' => 'muster']);

        $this->client->request('GET', sprintf('/admin/club/%s/edit', $club->id));
        $this->client->submitForm('Speichern', [
            'club[name]' => 'TTC Neu',
            'club[shortName]' => 'Neu',
            'club[legacyId]' => '42',
        ]);

        self::assertResponseRedirects();
        $club = refresh($club);
        self::assertSame('TTC Neu', $club->name);
        self::assertSame('muster', $club->slug);
        self::assertSame(42, $club->legacyId);

        $this->client->request('GET', sprintf('/admin/club/%s/edit', $club->id));
        $this->client->submitForm('Speichern', ['club[legacyId]' => '']);
        self::assertNull(refresh($club)->legacyId, 'It can be removed again');
    }

    private function createClub(string $name, string $shortName, ?int $legacyId = null): void
    {
        $this->client->request('GET', '/admin/club/new');
        $this->client->submitForm('Speichern', [
            'club[name]' => $name,
            'club[shortName]' => $shortName,
            'club[legacyId]' => (string) $legacyId,
        ]);
    }

    private function club(string $name): Club
    {
        $club = ClubFactory::repository()->findOneBy(['name' => $name]);
        self::assertInstanceOf(Club::class, $club);

        return $club;
    }
}
