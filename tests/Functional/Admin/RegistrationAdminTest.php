<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\PlayerRegistration;
use App\Factory\AppUserFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

#[ResetDatabase]
final class RegistrationAdminTest extends WebTestCase
{
    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
    }

    #[Test]
    public function dashboardLinksToPendingRegistrationsOfCurrentSeason(): void
    {
        $season = SeasonFactory::new()->current()->create();
        PlayerRegistrationFactory::createMany(2, ['season' => $season]);
        PlayerRegistrationFactory::createOne();

        $crawler = $this->client->request('GET', '/admin');
        self::assertSelectorExists('.content-body');
        self::assertSelectorTextNotContains('.content-body', 'Vereine', 'no club count on the dashboard');
        $this->client->click($crawler->selectLink('2 offene Spieleranmeldungen bestätigen')->link());

        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->client->getCrawler()->filter('tr[data-id]'));
    }

    #[Test]
    public function confirmsRegistrationAndAssignsLicenceNumber(): void
    {
        $registration = PlayerRegistrationFactory::createOne();

        $crawler = $this->client->request('GET', '/admin/player-registration');
        $this->client->submit(
            $crawler
                ->filter(sprintf('form[action*="/admin/player-registration/%s/confirm"]', $registration->id))
                ->form(),
        );
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', '1 Anmeldung bestätigt.');
        $registration = refresh($registration);
        self::assertTrue($registration->confirmed);
        self::assertGreaterThanOrEqual(5000, $registration->player->licenceNumber);
    }

    #[Test]
    public function confirmsSelectedRegistrations(): void
    {
        $registrations = PlayerRegistrationFactory::createMany(3);
        $crawler = $this->client->request('GET', '/admin/player-registration');
        $button = $crawler->filter('[data-action-name="confirmBatch"]');

        $this->client->request('POST', (string) $button->attr('data-action-url'), [
            'batchActionName' => 'confirmBatch',
            'entityFqcn' => PlayerRegistration::class,
            'batchActionUrl' => $button->attr('data-action-url'),
            'batchActionCsrfToken' => $button->attr('data-action-csrf-token'),
            'batchActionEntityIds' => [$registrations[0]->id->toRfc4122(), $registrations[1]->id->toRfc4122()],
        ]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', '2 Anmeldungen bestätigt.');
        self::assertTrue(refresh($registrations[0])->confirmed);
        self::assertTrue(refresh($registrations[1])->confirmed);
        self::assertFalse(refresh($registrations[2])->confirmed);
    }
}
