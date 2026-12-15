<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Audit\AuditAction;
use App\Domain\Match\GameResult;
use App\Domain\Match\SetScoreParser;
use App\Entity\AppUser;
use App\Entity\AuditLog;
use App\Entity\Game;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\PersonFactory;
use App\Tests\Functional\Match\MatchFixture;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The audit log in the admin: readable names of records and users, the history of a match including its games
 * (also deleted ones), old and new values by name, read-only and for the TK only.
 */
#[ResetDatabase]
final class AuditLogAdminTest extends WebTestCase
{
    private KernelBrowser $client;
    private MatchFixture $league;
    private MatchFixture $cup;
    private AppUser $tk;
    private Uuid $deletedGameId;
    private AuditLog $venueChange;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->league = new MatchFixture();
        $this->cup = new MatchFixture(cup: true, season: $this->league->match->competition->season);
        $this->tk = AppUserFactory::new()->tk()->create(['person' => PersonFactory::new([
            'firstName' => 'Tina',
            'lastName' => 'Kontrolle',
        ])]);

        // A game recorded without login (actor "System"), with its sets and players.
        $match = $this->league->match;
        $match->recordGame($match->competition->format->games()[0], GameResult::fromSets(array_map(
            SetScoreParser::parse(...),
            ['5', '-9', '10', '7'],
        ), 3), [$this->league->home[0]], [$this->league->away[0]]);
        $this->entityManager()->flush();

        // The TK moved the match to the away team's hall, and deleted a game recorded earlier.
        $now = new \DateTimeImmutable('2027-09-08 10:00');
        $this->deletedGameId = Uuid::v7();
        $this->venueChange = new AuditLog(
            TeamMatch::class,
            $match->id,
            AuditAction::Update,
            [
                'venue' => [
                    $match->homeTeam?->venue?->id->toRfc4122(),
                    $match->awayTeam?->venue?->id->toRfc4122(),
                ],
            ],
            $this->tk->id,
            $now,
        );
        $logs = [
            $this->venueChange,
            new AuditLog(
                Game::class,
                $this->deletedGameId,
                AuditAction::Create,
                [
                    'match' => $match->id->toRfc4122(),
                    'number' => 9,
                ],
                $this->tk->id,
                $now->modify('-1 hour'),
            ),
            new AuditLog(Game::class, $this->deletedGameId, AuditAction::Delete, [], $this->tk->id, $now),
        ];
        foreach ($logs as $log) {
            $this->entityManager()->persist($log);
        }

        $this->entityManager()->flush();
        $this->client->loginUser($this->tk);
    }

    #[Test]
    public function theListShowsRecordsAndUsersByName(): void
    {
        $crawler = $this->client->request('GET', '/admin/audit-log');

        self::assertResponseIsSuccessful();
        $text = $crawler->filter('table.datagrid')->text();
        self::assertStringContainsString('Heim 1 – Gast 1, 07.09.2027', $text);
        self::assertStringContainsString('Partie 1 · Heim 1 – Gast 1, 07.09.2027', $text);
        self::assertStringContainsString('1. Satz · Partie 1 · Heim 1 – Gast 1', $text);
        self::assertStringContainsString('Tina Kontrolle', $text);
        self::assertStringContainsString('System (Import, Konsole)', $text, 'changes without login');
        self::assertStringContainsString('(gelöscht)', $text);
        self::assertStringContainsString('Geändert', $text);
        self::assertSelectorExists('a[href*="/admin/audit-log"][href*="filters"]', 'history link per entry');
        self::assertSelectorNotExists('a[href$="/edit"]');
    }

    #[Test]
    public function theNamesOfAPageAreLoadedInBatches(): void
    {
        // The first request of a kernel also counts the setup's queries.
        $this->client->request('GET', '/admin/audit-log');
        $this->client->enableProfiler();
        $this->client->request('GET', '/admin/audit-log');

        self::assertResponseIsSuccessful();
        $profile = $this->client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);
        // A full page (50 entries of over a dozen types; 24 queries now): about one query per type, not per entry.
        self::assertLessThanOrEqual(30, $collector->getQueryCount());
    }

    #[Test]
    public function theHistoryOfAMatchContainsItsGamesAlsoDeletedOnes(): void
    {
        $crawler = $this->client->request('GET', $this->historyUrl($this->league->match->id));

        self::assertResponseIsSuccessful();
        $records = $crawler->filter('table.datagrid tbody tr')->each(static fn($row): string => $row->text());
        self::assertNotEmpty($records);
        foreach ($records as $record) {
            self::assertMatchesRegularExpression('/Heim 1 – Gast 1|\(gelöscht\)/', $record);
        }

        $all = implode("\n", $records);
        self::assertStringContainsString('Partie 1 ·', $all);
        self::assertStringContainsString('1. Satz ·', $all);
        self::assertStringContainsString('Spieler einer Partie', $all);
        self::assertStringContainsString('(gelöscht)', $all, 'the game deleted since');
        self::assertStringNotContainsString('CupHeim', $all, 'not the other match');
    }

    #[Test]
    public function theHistoryOfAPlayerContainsClassificationAndRegistration(): void
    {
        $crawler = $this->client->request('GET', $this->historyUrl($this->league->home[0]->id));

        self::assertResponseIsSuccessful();
        $text = $crawler->filter('table.datagrid')->text();
        self::assertStringContainsString('Klassierung', $text);
        self::assertStringContainsString('Spieleranmeldung', $text);
        self::assertStringNotContainsString('Partie', $text, 'games the player played belong to the match');
    }

    #[Test]
    public function theDetailShowsOldAndNewValuesByName(): void
    {
        $crawler = $this->client->request('GET', sprintf('/admin/audit-log/%s', $this->venueChange->id->toRfc4122()));

        self::assertResponseIsSuccessful();
        $row = $crawler->filter('table.audit-changes tbody tr');
        self::assertCount(1, $row);
        self::assertSame(['venue', 'Halle Heim', 'Halle Gast'], $row->children()->each(static fn($cell): string => trim(
            $cell->text(),
        )));
    }

    #[Test]
    public function theMatchListLinksToTheHistory(): void
    {
        $crawler = $this->client->request('GET', '/admin/team-match');

        self::assertResponseIsSuccessful();
        $hrefs = implode("\n", $crawler
            ->filter('a.action-history')
            ->each(static fn($link): string => urldecode((string) $link->attr('href'))));
        self::assertStringContainsString('/admin/audit-log', $hrefs);
        self::assertStringContainsString($this->league->match->id->toRfc4122(), $hrefs);
        self::assertStringContainsString($this->cup->match->id->toRfc4122(), $hrefs);
    }

    #[Test]
    public function theListCanBeFilteredByTypeActionAndUser(): void
    {
        $crawler = $this->client->request('GET', '/admin/audit-log/render-filters');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('option:contains("Klassierung")'), 'types by name');
        self::assertCount(1, $crawler->filter('option:contains("Tina Kontrolle")'), 'users by name');

        $crawler = $this->client->request(
            'GET',
            '/admin/audit-log?'
                . http_build_query([
                    'filters' => [
                        'entityClass' => ['comparison' => '=', 'value' => Game::class],
                        'actorId' => ['comparison' => '=', 'value' => $this->tk->id->toRfc4122()],
                    ],
                ]),
        );

        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('table.datagrid tbody tr');
        self::assertCount(2, $rows, 'the deleted game: created and deleted by the TK');
        self::assertStringContainsString('Gelöscht', $rows->first()->text());
    }

    #[Test]
    public function anEmptyLogCanBeOpened(): void
    {
        // As on the test instance right after its monthly reset: no entries, so no users for the filter.
        $this->connection()->executeStatement('DELETE FROM audit_log');

        $crawler = $this->client->request('GET', '/admin/audit-log');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('table.datagrid tbody tr td.field-datetime'));
        $this->client->request('GET', '/admin/audit-log/render-filters');
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function theLogIsReadOnlyAndForTheTkOnly(): void
    {
        $this->client->request('GET', sprintf('/admin/audit-log/%s/edit', $this->venueChange->id->toRfc4122()));
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser(AppUserFactory::new()->adminOf(ClubFactory::createOne())->create());
        $this->client->request('GET', '/admin/audit-log');
        self::assertResponseStatusCodeSame(403);
    }

    private function historyUrl(Uuid $id): string
    {
        return '/admin/audit-log?'
        . http_build_query([
            'filters' => ['entityId' => ['comparison' => '=', 'value' => $id->toRfc4122()]],
        ]);
    }

    private function connection(): Connection
    {
        /** @var Connection */
        return static::getContainer()->get(Connection::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface */
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
