<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Audit\AuditAction;
use App\Entity\AuditLog;
use App\Entity\Classification;
use App\Entity\LegacyImportKey;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Factory\AppUserFactory;
use App\Factory\ClassificationFactory;
use App\Factory\ClubFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\TeamFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\persist;
use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

/**
 * The person's detail page in the admin: where the person is used, and deleting it (e.g. a duplicate from the
 * legacy import) only while nothing refers to it.
 */
#[ResetDatabase]
final class PersonDeleteAdminTest extends WebTestCase
{
    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
    }

    #[Test]
    public function deletesAnUnusedPersonWithItsLegacyImportKeys(): void
    {
        $person = PersonFactory::createOne(['firstName' => 'Anna', 'lastName' => 'Doppelt']);
        $id = $person->id;
        persist(LegacyImportKey::class, ['key' => 'zh:official:12', 'entityId' => $id]);

        $crawler = $this->client->request('GET', $this->detailUrl($person));
        $delete = $crawler->filter('.action-delete');
        self::assertCount(1, $delete, 'The delete button on the detail page');
        $this->client->request('POST', (string) $delete->attr('href'), ['token' => $this->token($crawler)]);

        self::assertResponseRedirects();
        self::assertNull(repository(Person::class)->find($id));
        self::assertNull(
            repository(LegacyImportKey::class)->findOneBy(['entityId' => $id]),
            'The import key is removed with the person',
        );
        self::assertNotNull(
            repository(AuditLog::class)->findOneBy(['entityId' => $id, 'action' => AuditAction::Delete]),
            'The audit log keeps the deleted data',
        );
    }

    #[Test]
    public function aPlayerWithOnlyRegistrationsIsDeletedAlong(): void
    {
        $player = PlayerFactory::new()->withLicenceNumber(4711)->create();
        $registration = PlayerRegistrationFactory::createOne(['player' => $player]);
        $classification = ClassificationFactory::createOne(['player' => $player]);
        persist(LegacyImportKey::class, ['key' => 'zh:licence:4711', 'entityId' => $player->id]);
        [$personId, $playerId] = [$player->person->id, $player->id];
        [$registrationId, $classificationId] = [$registration->id, $classification->id];

        $crawler = $this->client->request('GET', $this->detailUrl($player->person));
        $delete = $crawler->filter('.action-delete');
        self::assertCount(1, $delete, 'Only registrations: the person can be deleted');
        $this->client->request('POST', (string) $delete->attr('href'), ['token' => $this->token($crawler)]);

        self::assertResponseRedirects();
        self::assertNull(repository(Person::class)->find($personId));
        self::assertNull(repository(Player::class)->find($playerId));
        self::assertNull(repository(PlayerRegistration::class)->find($registrationId));
        self::assertNull(repository(Classification::class)->find($classificationId));
        self::assertNull(repository(LegacyImportKey::class)->findOneBy(['entityId' => $playerId]));
        self::assertNotNull(
            repository(AuditLog::class)->findOneBy(['entityId' => $registrationId, 'action' => AuditAction::Delete]),
            'The audit log keeps the deleted registration',
        );
    }

    #[Test]
    public function aPlayerWhoTookPartAnAccountOrACaptainCannotBeDeleted(): void
    {
        $licensed = PlayerFactory::new()->withLicenceNumber(4711)->create();
        $regularTeam = TeamFactory::createOne();
        flush_after(static fn() => $regularTeam->replacePlayers([$licensed]));
        $player = $licensed->person;
        $account = AppUserFactory::createOne(['email' => 'konto@example.com'])->person;
        $captain = PersonFactory::createOne();
        $team = TeamFactory::createOne();
        flush_after(static fn() => $team->changeContact($captain, null));

        foreach ([
            [$player,  'Sie ist Spieler mit Lizenz 4711 und hat Spiele, Mannschaften oder Turniere.'],
            [$account, 'Sie hat ein Login-Konto (konto@example.com).'],
            [$captain, 'Sie ist Captain eines Teams.'],
        ] as [$person, $reason]) {
            $crawler = $this->client->request('GET', $this->detailUrl($person));
            self::assertCount(0, $crawler->filter('.action-delete'), $reason);

            // Requested anyway (an old page, or meanwhile in use): refused with the reason.
            $this->client->request('POST', $this->detailUrl($person) . '/delete', ['token' => $this->token($crawler)]);
            self::assertResponseRedirects($this->detailUrl($person));
            $this->client->followRedirect();
            self::assertSelectorTextContains('.alert-danger', $reason);
            self::assertNotNull(repository(Person::class)->find($person->id));
        }

        self::assertNotNull(refresh($team)->captain, 'The captaincy is not cleared');
    }

    #[Test]
    public function theDetailPageShowsWhereThePersonIsUsed(): void
    {
        $club = ClubFactory::createOne(['name' => 'TTC Muster']);
        $player = PlayerFactory::new()->withLicenceNumber(4711)->create();
        $person = $player->person;
        $account = AppUserFactory::new()->adminOf($club)->create(['person' => $person, 'email' => 'anna@example.com']);
        $team = TeamFactory::createOne();
        flush_after(static fn() => $team->changeContact($person, null));

        $this->client->request('GET', $this->detailUrl($person));

        self::assertSelectorTextSame(sprintf('a[href="/admin/player/%s"]', $player->id->toRfc4122()), 'Lizenz 4711');
        self::assertSelectorTextSame(
            sprintf('a[href="/admin/app-user/%s"]', $account->id->toRfc4122()),
            'anna@example.com',
        );
        self::assertSelectorTextContains('body', 'Club-Admin von TTC Muster');
        self::assertSelectorTextSame(sprintf('a[href="/admin/team/%s"]', $team->id->toRfc4122()), $team->name);
    }

    private function detailUrl(Person $person): string
    {
        return sprintf('/admin/person/%s', $person->id->toRfc4122());
    }

    private function token(Crawler $page): string
    {
        return (string) $page->filter('#action-confirmation-form input[name="token"]')->attr('value');
    }
}
