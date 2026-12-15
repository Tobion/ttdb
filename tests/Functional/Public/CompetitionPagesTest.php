<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Domain\Match\GameResult;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\MatchReport;
use App\Domain\Match\MatchReporter;
use App\Entity\MatchGroup;
use App\Factory\AppUserFactory;
use App\Factory\CompetitionFactory;
use App\Factory\PersonFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Tests\Functional\Match\MatchFixture;
use App\Tests\Support\LeagueTeamTrait;
use App\Tests\Support\NoMissingTranslationsTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;

/**
 * Public season, league, group, team and schedule pages (SPEC §4.1) for anonymous visitors.
 */
final class CompetitionPagesTest extends WebTestCase
{
    use LeagueTeamTrait;
    use ClockSensitiveTrait;
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

    private KernelBrowser $client;
    private MatchFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-09-01 12:00');
        $this->client = static::createClient();
        $this->fixture = new MatchFixture();
    }

    #[Test]
    public function homeShowsUpcomingMatchesAndTheNavigationLeadsToTheCurrentSeason(): void
    {
        $this->client->enableProfiler();
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('main', 'Nächste Spiele');
        self::assertSelectorTextContains('main table.match-list', 'Heim 1');
        self::assertSelectorExists(
            sprintf('nav a[href="/league/%s"]', $this->fixture->match->competition->id->toRfc4122()),
            '"Meisterschaft" shows the league standings',
        );
        self::assertSelectorExists('.season-cards a[href="/season/zh-2027-28/schedule"]');
    }

    #[Test]
    public function standingsAndResultsAfterAMatch(): void
    {
        $this->enterResult(homeGames: 7);
        $group = $this->fixture->match->group;
        \assert(null !== $group, description: 'league match');

        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', '/season/zh-2027-28');
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        $crawler = $this->client->click($crawler->selectLink('Gruppe A1')->link());

        self::assertSelectorTextSame('h1', 'Kategorie A – Gruppe A1');
        self::assertSelectorTextSame('nav.breadcrumb', 'Saison 2027/28 › Mannschaftsmeisterschaft');
        self::assertSelectorTextContains('table.standings thead [popover]', 'Punkte = gewonnene Spiele');
        self::assertSelectorNotExists('main > p.hint', 'The rule set is only explained in the column header');
        $rows = $crawler->filter('table.standings tbody tr');
        self::assertCount(2, $rows);
        self::assertSame(['1', 'Heim 1', '1', '1', '0', '0', '7:3', '7'], self::cells($rows->eq(0)));
        // Each row is an anchor (#team-…, linked from the club page).
        $home = $this->fixture->match->homeTeam;
        self::assertNotNull($home);
        self::assertSame('team-' . $home->id->toRfc4122(), $rows->eq(0)->attr('id'));
        self::assertSame(['2', 'Gast 1', '1', '0', '0', '1', '3:7', '3'], self::cells($rows->eq(1)));
        // Set counts only (no set scores): no balls.
        self::assertSelectorTextSame('table.standings tbody [popover]', 'Sätze 21:9');
        // No zones set: no markers
        self::assertSelectorNotExists('table.standings tr[class*="standings__row--"]');

        // One promotion and one relegation place (WR 11.3: decided by the TK)
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface, description: 'entity manager');
        $stored = $entityManager->find(MatchGroup::class, $group->id);
        \assert($stored instanceof MatchGroup, description: 'group');
        $stored->changeZones(1, 1);
        $entityManager->flush();
        $crawler = $this->client->request('GET', '/group/' . $group->id->toRfc4122());
        $rows = $crawler->filter('table.standings tbody tr');
        self::assertStringContainsString('standings__row--promotion', (string) $rows->eq(0)->attr('class'));
        self::assertStringContainsString('standings__row--relegation', (string) $rows->eq(1)->attr('class'));
        self::assertSame('Aufstieg', $rows->eq(0)->attr('title'), 'explained on hover');
        self::assertSelectorTextContains('table.match-list', '7:3');
        // The match page describes the result for link previews.
        $this->client->request('GET', '/match/' . $this->fixture->match->id->toRfc4122());
        self::assertSelectorExists(
            'head meta[property="og:description"][content^="Heim 1 – Gast 1 7:3 · Mannschaftsmeisterschaft"]',
        );
        $this->client->back();
        // The winner (Heim 1, 7:3) in bold.
        self::assertSelectorTextSame('table.match-list td.match-winner', 'Heim 1');
        self::assertSelectorCount(1, 'table.match-list td.match-winner');

        $this->client->request('GET', '/league/' . $group->category->competition->id->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h2', 'Kategorie A – Gruppe A1');
        self::assertSelectorCount(2, 'table.standings tbody tr');

        $this->client->request('GET', '/');
        self::assertSelectorTextContains('main', 'Letzte Resultate');
        self::assertSelectorTextContains('main table.match-list', '7:3');
    }

    #[Test]
    public function teamPageShowsScheduleAndPlayerUsage(): void
    {
        $this->enterResult(homeGames: 10);

        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', '/team/' . self::leagueTeamId('Heim', 1));

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('h1', 'Heim 1');
        self::assertSelectorTextSame(
            'nav.breadcrumb',
            'Saison 2027/28 › Mannschaftsmeisterschaft › Kategorie A – Gruppe A1',
        );
        self::assertSelectorTextContains('table.match-list', '10:0');
        self::assertSelectorTextContains('table.usage', 'Stammspieler');
        self::assertSelectorTextContains('table.usage th [popover]', 'Einsätze für diese Mannschaft');
        self::assertSelectorNotExists('main > p.hint', 'The explanation is only in the column headers');
        self::assertSame(
            ['Spieler, Heim1', '5', '1', '3:0'],
            self::cells($crawler->filter('table.usage tbody tr')->eq(1)),
        );
        self::assertSelectorTextContains('main', 'Spieler, Heim1 / Spieler, Heim2');
        self::assertSelectorTextNotContains('table.usage', 'Ersatzspieler', 'No substitutes played');
    }

    #[Test]
    public function theCaptainsContactDataIsShownAfterLogin(): void
    {
        $team = $this->fixture->match->homeTeam;
        self::assertNotNull($team);
        $captain = PersonFactory::createOne(['firstName' => 'Clara', 'lastName' => 'Captain']);
        $captain->changeContact('clara@example.com', '079 123 45 67');
        flush_after(static fn() => $team->changeContact($captain, $team->venue));

        $this->client->request('GET', '/team/' . self::leagueTeamId('Heim', 1));
        self::assertSelectorTextContains('main dl', 'Clara Captain');
        self::assertSelectorTextContains('main dl', 'Kontaktdaten sind nach dem Anmelden sichtbar.');
        self::assertSelectorNotExists('main a[href="mailto:clara@example.com"]');

        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', '/team/' . self::leagueTeamId('Heim', 1));
        self::assertSelectorExists('main a[href="mailto:clara@example.com"]');
        self::assertSelectorTextNotContains('main dl', 'Kontaktdaten sind nach dem Anmelden sichtbar.');
    }

    #[Test]
    public function scheduleCanBeFiltered(): void
    {
        $other = new MatchFixture(cup: true, season: $this->fixture->match->competition->season);

        $this->client->enableProfiler();
        $this->client->request('GET', '/season/zh-2027-28/schedule');
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorCount(2, 'table.match-list tbody tr');

        $this->client->submitForm('Filtern', ['club' => 'cupheim'], 'GET');
        self::assertSelectorCount(1, 'table.match-list tbody tr');
        self::assertSelectorTextContains('table.match-list', 'CupHeim 1');
        self::assertStringContainsString('club=cupheim', (string) $this->client->getRequest()->getQueryString());

        $this->client->request('GET', '/season/zh-2027-28/schedule', ['from' => '2027-09-08']);
        self::assertSelectorTextContains('main', 'Keine Spiele.');

        $this->client->request('GET', '/season/zh-2027-28/schedule', [
            'to' => '2027-09-07',
            'category' => $other->match->homeTeam?->category?->id->toRfc4122(),
        ]);
        self::assertSelectorCount(1, 'table.match-list tbody tr');

        $this->client->request('GET', '/season/zh-2027-28/schedule', ['from' => 'gestern']);
        self::assertResponseStatusCodeSame(422);
    }

    #[Test]
    public function pastSeasonIsBrowsable(): void
    {
        SeasonFactory::new()->forYear(2026)->create();

        $this->client->request('GET', '/season/zh-2027-28');
        $this->client->clickLink('2026/27');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Saison 2026/27');
        self::assertSelectorTextContains('.season-notice', 'Saison 2026/27 (abgeschlossen).');
    }

    #[Test]
    public function unknownPagesReturnNotFound(): void
    {
        $season = $this->fixture->match->competition->season;
        $cup = CompetitionFactory::new()->cup()->create(['season' => $season]);
        $cupTeam = TeamFactory::createOne(['competition' => $cup]);

        foreach ([
            '/season/1999-00',
            '/team/01a00000-0000-7000-8000-000000000000',
            '/team/' . $cupTeam->id->toRfc4122(),
            '/league/' . $cup->id->toRfc4122(),
        ] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
    }

    private function enterResult(int $homeGames): void
    {
        $games = [];

        foreach (MatchFormat::League3v3->games() as $definition) {
            $games[$definition->number] = $definition->number <= $homeGames
                ? GameResult::fromSetCount(3, 0, 3)
                : GameResult::fromSetCount(0, 3, 3);
        }

        $reporter = self::getContainer()->get(MatchReporter::class);
        \assert($reporter instanceof MatchReporter, description: 'match reporter service');
        $lineup = array_combine(['A', 'B', 'C', 'X', 'Y', 'Z'], [...$this->fixture->home, ...$this->fixture->away]);
        $doubles = [
            'home' => array_slice($this->fixture->home, offset: 0, length: 2),
            'away' => array_slice($this->fixture->away, offset: 0, length: 2),
        ];
        flush_after(fn() => $reporter->enter($this->fixture->match, new MatchReport($lineup, $doubles, $games), null));
    }

    /**
     * @return list<string>
     */
    private static function cells(\Symfony\Component\DomCrawler\Crawler $row): array
    {
        return $row->filter('td')->each(static fn(\Symfony\Component\DomCrawler\Crawler $cell): string => trim(
            $cell->filter('button')->count() > 0 ? $cell->filter('button')->text() : $cell->text(),
        ));
    }
}
