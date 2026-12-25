<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\AppUserFactory;
use App\Tests\Functional\Match\MatchFixture;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

/**
 * The admin dashboard lists the overdue results of the current seasons (SPEC §2.2) with their reminder status.
 */
#[ResetDatabase]
final class OverdueResultsAdminTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    #[Test]
    public function dashboardListsOverdueResultsWithTheReminderStatus(): void
    {
        $client = self::createClient();
        $fixture = new MatchFixture(); // 2027-09-07 20:00
        $client->loginUser(AppUserFactory::new()->tk()->create());

        self::mockTime('2027-09-09 12:00');
        $client->request('GET', '/admin');
        self::assertSelectorTextContains('body', 'Keine ausstehenden Resultate.');

        $fixture->match->markReminded(new \DateTimeImmutable('2027-09-09 09:00'));
        save($fixture->match);
        self::mockTime('2027-09-10 12:00');
        $client->enableProfiler();
        $client->request('GET', '/admin');

        self::assertNoMissingTranslations($client);
        self::assertSelectorTextContains('.overdue-results', 'Heim 1 – Gast 1');
        self::assertSelectorTextContains('.overdue-results', '07.09.2027 20:00');
        self::assertSelectorTextContains('.overdue-results', 'erinnert am 09.09.2027');
        self::assertSelectorExists(sprintf(
            '.overdue-results a[href="/match/%s/edit"]',
            $fixture->match->id->toRfc4122(),
        ));
    }

    #[Test]
    public function dashboardListsCupMatchesWithoutADate(): void
    {
        $client = self::createClient();
        self::mockTime('2027-09-01 12:00');
        $fixture = new MatchFixture(cup: true);
        $client->loginUser(AppUserFactory::new()->tk()->create());
        $client->request('GET', '/admin');
        self::assertSelectorNotExists('.undated-cup-matches');

        $fixture->match->reschedule(null, null);
        save($fixture->match);
        $client->enableProfiler();
        $client->request('GET', '/admin');

        self::assertNoMissingTranslations($client);
        self::assertSelectorTextContains('.undated-cup-matches', 'CupHeim 1 – CupGast 1');
        self::assertSelectorNotExists('.undated-cup-matches .badge');
        self::assertSelectorExists(sprintf(
            '.undated-cup-matches a[href="/match/%s"]',
            $fixture->match->id->toRfc4122(),
        ));
    }

    #[Test]
    public function dashboardMarksCupMatchesWithoutADateAfterTheDeadline(): void
    {
        $client = self::createClient();
        $fixture = new MatchFixture(cup: true);
        $category = $fixture->match->homeTeam?->category;
        self::assertNotNull($category);
        $category->publishBracket(new \DateTimeImmutable('2027-09-01'));
        $category->changeRoundDeadline(1, new \DateTimeImmutable('2027-10-29'));
        save($category);
        $fixture->match->placeInBracket($category, 1, 0);
        $fixture->match->reschedule(null, null);
        save($fixture->match);
        $client->loginUser(AppUserFactory::new()->tk()->create());

        self::mockTime('2027-10-29 23:00');
        $client->request('GET', '/admin');
        self::assertSelectorTextContains('.undated-cup-matches', '29.10.2027');
        self::assertSelectorNotExists('.undated-cup-matches .badge');

        self::mockTime('2027-10-30 08:00');
        $client->request('GET', '/admin');
        self::assertSelectorTextContains('.undated-cup-matches .badge', 'überfällig');
    }
}
