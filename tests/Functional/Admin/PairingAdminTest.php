<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Match\GameResult;
use App\Domain\Match\MatchReport;
use App\Domain\Match\MatchReporter;
use App\Entity\MatchScheduleChange;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Factory\MatchGroupFactory;
use App\Tests\Functional\Match\MatchFixture;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

final class PairingAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private MatchFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->fixture = new MatchFixture();
    }

    #[Test]
    public function createsPairingAtTheHomeVenue(): void
    {
        $match = $this->fixture->match;

        $this->client->request('GET', '/admin/team-match/new');
        $this->client->submitForm('Speichern', [
            'pairing[group]' => $match->group?->id->toRfc4122(),
            'pairing[homeTeam]' => $match->awayTeam?->id->toRfc4122(),
            'pairing[awayTeam]' => $match->homeTeam?->id->toRfc4122(),
            'pairing[scheduledAt]' => '2028-02-08T20:00',
        ]);

        self::assertResponseRedirects();
        $created = repository(TeamMatch::class)->findOneBy(['homeTeam' => $match->awayTeam]);
        self::assertInstanceOf(TeamMatch::class, $created);
        self::assertSame('Halle Gast', $created->venue?->name);
        self::assertTrue($match->group?->id->equals($created->group?->id));
    }

    #[Test]
    public function rejectsTeamOutsideTheGroup(): void
    {
        $match = $this->fixture->match;
        $otherGroup = MatchGroupFactory::createOne(['category' => $match->group?->category, 'name' => 'Gruppe A2']);

        $this->client->request('GET', '/admin/team-match/new');
        $this->client->submitForm('Speichern', [
            'pairing[group]' => $otherGroup->id->toRfc4122(),
            'pairing[homeTeam]' => $match->homeTeam?->id->toRfc4122(),
            'pairing[awayTeam]' => $match->homeTeam?->id->toRfc4122(),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Eine Mannschaft kann nicht gegen sich selbst spielen.');
        self::assertSelectorTextContains('body', 'Heim 1 spielt nicht in dieser Gruppe.');
    }

    #[Test]
    public function rescheduleIsRecorded(): void
    {
        $this->client->request('GET', sprintf('/admin/team-match/%s/edit', $this->fixture->match->id));
        $this->client->submitForm('Speichern', ['pairing[scheduledAt]' => '2027-09-21T20:00']);

        self::assertResponseRedirects();
        self::assertEquals(new \DateTimeImmutable('2027-09-21 20:00'), refresh($this->fixture->match)->scheduledAt);
        $change = repository(MatchScheduleChange::class)->findOneBy([]);
        self::assertInstanceOf(MatchScheduleChange::class, $change);
        self::assertEquals(
            new \DateTimeImmutable('2027-09-07 20:00'),
            $change->oldScheduledAt,
            'Compares the instant (Postgres returns UTC).',
        );
    }

    #[Test]
    public function onlyMatchesWithoutResultCanBeDeletedAndUnknownPlayersAreListed(): void
    {
        $open = $this->fixture->match;
        $played = new MatchFixture(cup: true, season: $open->competition->season)->match;
        $this->enterWithUnknownPlayer($played);

        $crawler = $this->client->request('GET', '/admin/team-match');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter(sprintf('tr[data-id="%s"] .action-delete', $open->id)));
        self::assertCount(0, $crawler->filter(sprintf('tr[data-id="%s"] .action-delete', $played->id)));
        self::assertSame(
            '/match/' . $open->id->toRfc4122(),
            $crawler->filter(sprintf('tr[data-id="%s"] .action-report', $open->id))->attr('href'),
            'The match page is a public page, not a page inside the admin.',
        );

        $crawler = $this->client->request('GET', '/admin/team-match?unknown=1');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('tbody tr[data-id]'));
        self::assertCount(1, $crawler->filter(sprintf('tr[data-id="%s"]', $played->id)));
    }

    private function enterWithUnknownPlayer(TeamMatch $match): void
    {
        $won = GameResult::fromSetCount(3, 0, 3);
        $games = [];

        foreach ($match->competition->format->games() as $definition) {
            $games[$definition->number] = $won;
        }

        $reporter = self::getContainer()->get(MatchReporter::class);
        \assert($reporter instanceof MatchReporter, description: 'match reporter service');
        flush_after(static fn() => $reporter->enter(
            $match,
            new MatchReport(
                ['A' => null, 'B' => null, 'Y' => null, 'Z' => null],
                ['home' => [], 'away' => []],
                $games,
                null,
                null,
                null,
            ),
            null,
        ));
    }
}
