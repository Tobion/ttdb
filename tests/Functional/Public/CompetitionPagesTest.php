<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Domain\Match\GameResult;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\MatchReport;
use App\Domain\Match\MatchReporter;
use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Factory\AppUserFactory;
use App\Factory\CompetitionFactory;
use App\Factory\PersonFactory;
use App\Factory\RegionFactory;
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
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;

/**
 * Public season, league, group, team and schedule pages (SPEC §4.1) for anonymous visitors.
 */
#[ResetDatabase]
final class CompetitionPagesTest extends WebTestCase
{
    use LeagueTeamTrait;
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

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
        self::assertSelectorTextContains('main', '7-Tage-Vorschau');
        self::assertSelectorTextContains('main table.match-list', 'Heim 1');
        self::assertSelectorTextNotContains('main table.match-list', '(Zürich)', 'a single region: not named');
        self::assertSelectorExists(
            sprintf('nav a[href="/league/%s"]', $this->fixture->match->competition->id->toRfc4122()),
            '"Meisterschaft" shows the league standings',
        );
        self::assertSelectorExists('.season-cards a[href="/season/zh-2027-28/schedule"]');
    }

    #[Test]
    public function homeListsPlayedMatchesStillAwaitingTheirResult(): void
    {
        $this->client->request('GET', '/');
        self::assertSelectorTextNotContains('main', 'Resultat ausstehend', 'nothing played yet');

        self::mockTime('2027-09-07 22:00');
        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        // The match is listed under "Resultat ausstehend" and no longer under "7-Tage-Vorschau".
        $awaiting = $crawler->filterXPath('//main//h2[.="Resultat ausstehend"]/following-sibling::div[1]');
        self::assertStringContainsString('Heim 1', $awaiting->text());
        self::assertStringContainsString('offen', $awaiting->text());
        $upcoming = $crawler->filterXPath('//main//h2[.="7-Tage-Vorschau"]/following-sibling::*[1]');
        self::assertSame('Keine Spiele in den nächsten 7 Tagen.', $upcoming->text());
    }

    #[Test]
    public function homeListsTheMatchesOfAllRegionsInOneListEach(): void
    {
        $bern = RegionFactory::createOne(['name' => 'Region Bern', 'shortName' => 'Bern', 'slug' => 'be']);
        new MatchFixture(
            cup: true,
            season: SeasonFactory::new(['region' => $bern])->forYear(2027)->current()->create(),
        );

        $crawler = $this->client->request('GET', '/');
        self::assertSelectorCount(2, '.season-links');
        self::assertCount(1, $crawler->filterXPath('//main//h2[.="7-Tage-Vorschau"]'));
        $upcoming = $crawler->filterXPath('//main//h2[.="7-Tage-Vorschau"]/following-sibling::div[1]//tbody/tr');
        self::assertCount(2, $upcoming);

        self::mockTime('2027-09-07 22:00');
        $crawler = $this->client->request('GET', '/');
        self::assertCount(1, $crawler->filterXPath('//main//h2[.="Resultat ausstehend"]'));
        $awaiting = $crawler->filterXPath('//main//h2[.="Resultat ausstehend"]/following-sibling::div[1]//tbody/tr');
        self::assertCount(2, $awaiting);
        self::assertSame(
            ['Heim 1', 'CupHeim 1'],
            $awaiting->each(static fn($row): string => $row->filter('td')->eq(2)->text()),
        );
        // Several regions: the group column names the region.
        $groups = $awaiting->each(static fn($row): string => $row->filter('td')->eq(1)->text());
        self::assertSame('Gruppe A1 (Zürich)', $groups[0]);
        self::assertStringEndsWith('(Bern)', $groups[1]);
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
        // Four key figures: the played games are on the players' card
        self::assertCount(4, $crawler->filter('.stat-cards > div'));
        self::assertSelectorTextContains('.stat-cards > div:first-child', '10 Einzel/Doppel gespielt');
        self::assertSelectorTextContains('.stat-cards > div:last-child', 'Traumpaar 1:0 Siege');
        self::assertCount(2, $crawler->filter('.stat-cards > div:last-child a[href^="/player/"]'));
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
        self::assertSelectorTextSame('table.standings tbody [popover]', 'Sätze 21:9 (+12)');
        self::assertSame('Sätze 9:21 (−12)', $rows->eq(1)->filter('[popover]')->text());
        self::assertSelectorTextContains('table.standings thead', 'Bg.');
        // No zones set: no markers
        self::assertSelectorNotExists('table.standings tr[class*="standings__row--"]');
        // No club logo: nothing in front of the team name.
        self::assertCount(0, $rows->filter('.standings__logo'));

        // One promotion and one relegation place (WR 11.3: decided by the TK)
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        \assert($entityManager instanceof EntityManagerInterface, description: 'entity manager');
        $stored = $entityManager->find(MatchGroup::class, $group->id);
        \assert($stored instanceof MatchGroup, description: 'group');
        $stored->changeZones(1, 1);
        $storedHome = $entityManager->find(Team::class, $home->id);
        \assert($storedHome instanceof Team, description: 'home team');
        $storedHome->club->changeLogo('heim.png');
        $entityManager->flush();
        $crawler = $this->client->request('GET', '/group/' . $group->id->toRfc4122());
        $rows = $crawler->filter('table.standings tbody tr');
        self::assertStringEndsWith('/heim.png', (string) $rows->eq(0)->filter('img.standings__logo')->attr('src'));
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
        // The cells are named for the phone layout (a block per match, app.css).
        self::assertSelectorTextSame('table.match-list td.match-list__home', 'Heim 1');
        self::assertSelectorTextSame('table.match-list td.match-list__away', 'Gast 1');
        self::assertSelectorTextSame('table.match-list td.match-list__result', '7:3');
        self::assertSelectorExists('table.match-list td.match-list__date time');

        $this->client->request('GET', '/league/' . $group->category->competition->id->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h2', 'Kategorie A – Gruppe A1');
        self::assertSelectorCount(2, 'table.standings tbody tr');

        self::mockTime('2027-09-08 12:00');
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('main', '7-Tage-Rückschau');
        self::assertSelectorTextContains('main table.match-list', '7:3');
        self::assertSelectorTextNotContains('main', 'Resultat ausstehend', 'the result is entered');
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
        // The competitions by their short names: "Heim 1 (Meisterschaft)", "Meisterschaft – Kategorie A".
        self::assertSelectorTextContains('select[name="team"]', 'Heim 1 (Meisterschaft)');
        self::assertSelectorTextContains('select[name="category"]', 'Meisterschaft – Kategorie A');
        self::assertSelectorTextNotContains('select[name="category"]', 'Mannschaftsmeisterschaft');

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
        self::assertSelectorTextContains('.page-bar .season-notice', 'Abgeschlossen');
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
