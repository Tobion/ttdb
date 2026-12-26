<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\BlockedDate;
use App\Entity\Person;
use App\Factory\AppUserFactory;
use App\Factory\PersonFactory;
use App\Factory\SeasonFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class PersonAndBlockedDateAdminTest extends WebTestCase
{
    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
    }

    #[Test]
    public function createsPersonWithAddress(): void
    {
        $this->client->request('GET', '/admin/person/new');
        self::assertSelectorExists('label.required[for="person_lastName"]');
        self::assertSelectorNotExists('legend.required');
        $this->client->submitForm('Speichern', [
            'person[firstName]' => 'Anna',
            'person[lastName]' => 'Muster',
            'person[email]' => 'Anna@Example.com',
            'person[address][city]' => 'Zürich',
        ]);

        self::assertResponseRedirects();
        $person = PersonFactory::repository()->findOneBy(['lastName' => 'Muster']);
        self::assertInstanceOf(Person::class, $person);
        self::assertSame('anna@example.com', $person->email);
        self::assertSame('Zürich', $person->address->city);
    }

    #[Test]
    public function anEmailBelongsToOnePerson(): void
    {
        PersonFactory::new()->withEmail('anna@example.com')->create();
        $other = PersonFactory::new()->withEmail('berta@example.com')->create();
        $url = sprintf('/admin/person/%s/edit', $other->id);

        $this->client->request('GET', $url);
        $this->client->submitForm('Speichern', ['person[email]' => 'Anna@Example.com']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'bereits bei einer anderen Person erfasst');

        // Its own address is no conflict.
        $this->client->request('GET', $url);
        $this->client->submitForm('Speichern', ['person[phoneMobile]' => '079 000 00 00']);

        self::assertResponseRedirects();
    }

    #[Test]
    public function createsBlockedDateForCurrentSeason(): void
    {
        $season = SeasonFactory::new()->forYear(2027)->current()->create();

        $this->client->request('GET', '/admin/blocked-date/new');
        $this->client->submitForm('Speichern', [
            'blocked_date[dateFrom]' => '2027-12-20',
            'blocked_date[dateTo]' => '2028-01-07',
            'blocked_date[reason]' => 'Weihnachtsferien',
        ]);

        self::assertResponseRedirects();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $blocked = $entityManager->getRepository(BlockedDate::class)->findOneBy(['reason' => 'Weihnachtsferien']);
        self::assertInstanceOf(BlockedDate::class, $blocked);
        self::assertTrue($blocked->season->id->equals($season->id));
    }
}
