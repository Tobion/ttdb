<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Domain\Match\Forfeit;
use App\Domain\Match\GameResult;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\MatchReport;
use App\Domain\Match\MatchReporter;
use App\Domain\Tournament\CategoryAssignment;
use App\Entity\Club;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Factory\ClassificationFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Factory\VenueFactory;
use App\Tests\Functional\Match\MatchFixture;
use App\Tests\Support\LeagueTeamTrait;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

/**
 * Player page (SPEC §2.5) and club pages (SPEC §4.1).
 */
#[ResetDatabase]
final class PlayerAndClubPagesTest extends WebTestCase
{
    use LeagueTeamTrait;
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-11-01 12:00');
        $this->client = static::createClient();
    }

    #[Test]
    public function matchOfAPreviousSeasonLinksToThePlayersStatsOfThatSeason(): void
    {
        SeasonFactory::new()->forYear(2027)->current()->create();
        $fixture = new MatchFixture(season: SeasonFactory::new()->forYear(2026)->create());
        $this->enterResult($fixture);
        $player = $fixture->home[0];

        $crawler = $this->client->request('GET', '/match/' . $fixture->match->id->toRfc4122());
        $link = $crawler->filter('table.lineup')->selectLink('Spieler, Heim1')->link();
        self::assertSame(
            sprintf('http://localhost/player/%s?season=zh-2026-27', $player->id->toRfc4122()),
            $link->getUri(),
        );

        $this->client->enableProfiler();
        $this->client->click($link);
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextSame('h1', 'Heim1 Spieler');
        self::assertSelectorTextContains('.record-card', '2:1');
        self::assertSelectorTextContains('.record-card', '67 % der Einzel gewonnen');
        self::assertSelectorTextContains('.record-card:nth-child(2)', 'Doppel');
        // The opponents have no classification here: no average.
        self::assertSelectorTextNotContains('.record-cards', 'Ø Klassierung der Gegner');
        self::assertSelectorCount(3, 'table.player-games .result--won', 'A-X, C-Z and the doubles');
        self::assertSelectorCount(1, 'table.player-games .result--lost');
        self::assertSelectorTextSame('.game-section h3', 'Mannschaftsmeisterschaft · Kategorie A – Gruppe A1');
        // One table per section, the games in game order (A plays games 1, 5, 7 and 10); singles and doubles
        // record as caption.
        self::assertSelectorCount(1, '.game-section table.player-games');
        self::assertSelectorTextSame('table.player-games caption', 'Einzel 2:1 | Doppel 1:0');
        self::assertSame(
            ['A-X', 'A-Z', 'Doppel', 'A-Y'],
            $this->client
                ->getCrawler()
                ->filter('table.player-games tr.player-game')
                ->each(static fn(Crawler $row): string => (string) $row->attr('data-game')),
        );
        // The doubles partner below the result: "won with …".
        self::assertSelectorTextContains('tr[data-game="Doppel"] .player-game__result', 'mit');
        self::assertSelectorTextSame('.player-game__match a', '07.09.27 · gegen Gast 1 (7:3)');
        $this->client->request('GET', sprintf('/player/%s?season=zh-2026-27', $fixture->away[0]->id->toRfc4122()));
        self::assertSelectorTextSame(
            '.player-game__match a',
            '07.09.27 · gegen Heim 1 (3:7)',
            'Score from the own team\'s side',
        );
        $this->client->back();
        self::assertSelectorCount(1, '.player-game__match', 'Once per team match, spanning its games');
        self::assertSame(
            '4',
            $this->client->getCrawler()->filter('.player-game__match')->first()->attr('rowspan'),
            'A-X, A-Z, the doubles, A-Y',
        );
        self::assertSelectorExists(sprintf(
            '.player-game__match a[href="/match/%s"]',
            $fixture->match->id->toRfc4122(),
        ));
        self::assertSelectorExists(
            'table.player-games a[href$="?season=zh-2026-27"]',
            'Opponents link to the same season',
        );

        // The Elo rating (SPEC §2.5): the season's value and the points per match here, the history on the
        // career page
        self::assertSelectorTextContains('.player-meta', 'Elo ');
        self::assertSelectorExists('.player-meta .elo-change[title="Veränderung in dieser Saison"]');
        self::assertSelectorNotExists(
            '.player-meta [popover]',
            'no popover: the Elo classification is shown in brackets',
        );
        self::assertSelectorTextContains('.player-game__match .elo-change', 'Elo');
        self::assertSelectorNotExists('section.rating');
        $this->client->clickLink('Karriere');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('section.rating svg.rating-graph polyline');
        self::assertSelectorTextNotContains('section.career-stats', 'Elo-Leistung');
        self::assertSelectorTextContains('section.career-stats', 'Bester Sieg');
        self::assertSelectorTextContains('section.career-stats', 'entspricht Klassierung');
        self::assertSelectorTextContains('section.career-stats', 'Heimvorteil?');
        self::assertSelectorExists(
            sprintf('section.career-stats a[href="/match/%s"]', $fixture->match->id->toRfc4122()),
            'best win and worst loss link to the match',
        );
        self::assertSelectorExists('section.career-stats a[href$="/career"]', 'players link to their career page');
        self::assertSelectorNotExists('section.career-stats a[href*="?season="]');
        self::assertSelectorTextNotContains('section.career-stats', 'Comebacks', 'no set scores');
        self::assertSelectorTextNotContains('section.career-stats', 'Engagement', 'never captain');
        self::assertSelectorTextContains('section.career-stats', 'Heim: 1 Begegnung');
        self::assertSelectorTextNotContains('section.career-stats', 'Auswärts:');
        self::assertSelectorTextContains('section.career-stats', 'Häufigster:');
        self::assertSelectorTextNotContains(
            'section.career-stats',
            'Angstgegner',
            'Angst- and Lieblingsgegner need at least two singles',
        );
        self::assertSelectorExists('svg.rating-graph text.rating-graph__class', 'classification bands');
        self::assertSelectorTextContains('section.rating', 'Elo aktuell');
        self::assertSelectorExists('section.rating a[href="/help/elo"]');
        self::assertSelectorTextContains('table.career-table tbody tr', '2026/27');
        self::assertSelectorTextContains('table.career-table tbody [popover]', 'Elo ');
        self::assertSelectorExists('.pills a[aria-current="page"].pills__career');
        $this->client->request('GET', sprintf('/player/%s/career', $fixture->away[0]->id->toRfc4122()));
        self::assertSelectorTextContains('section.career-stats', 'Auswärts: 1 Begegnung');
        self::assertSelectorTextNotContains('section.career-stats', 'Heim:');
        $this->client->back();
        $this->client->clickLink('2026/27');
        self::assertSelectorTextSame('.pills a[aria-current="page"]', '2026/27');

        // Without a season, a player not active in the current season goes to their career page.
        $this->client->request('GET', '/player/' . $player->id->toRfc4122());
        self::assertResponseRedirects(sprintf('/player/%s/career', $player->id->toRfc4122()));

        $this->client->request('GET', '/player/' . $player->id->toRfc4122() . '?season=1999-00');
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function playerWithoutGamesInTheSeason(): void
    {
        $fixture = new MatchFixture();

        $this->client->request('GET', '/player/' . $fixture->home[2]->id->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'In dieser Saison noch keine Spiele.');
        self::assertSelectorTextContains('.player-meta', 'Klassierung 5');
        self::assertSelectorTextContains('.player-teams', 'Heim 1');
        self::assertSelectorTextContains('.player-teams', 'Stammspieler');
        self::assertSelectorTextContains('.player-teams', '· Meisterschaft ·');
        self::assertSelectorTextNotContains('.player-meta', 'Elo', 'no rating without games');

        $this->client->clickLink('Karriere');
        self::assertSelectorTextContains('main', 'Noch kein Elo-Wert');
        self::assertSelectorNotExists('section.career-stats', 'no games, never captain, no report entered');

        // Entered a match report: a card even without games.
        $match = refresh($fixture->match);
        $captain = refresh($fixture->home[2])->person;
        $account = AppUserFactory::createOne(['person' => $captain]);
        flush_after(static fn() => $match->markEntered($account, new \DateTimeImmutable()));
        $this->client->request('GET', sprintf('/player/%s/career', $fixture->home[2]->id->toRfc4122()));
        self::assertSelectorTextContains('section.career-stats', 'Engagement');
        self::assertSelectorTextContains('section.career-stats', '1 Resultat erfasst');
        self::assertSelectorTextNotContains('section.career-stats', 'Captain');

        // The results of a tournament group count as a report as well.
        $tournament = CompetitionFactory::new()->tournament()->create(['season' => $match->competition->season]);
        $round = new TournamentRound(
            $tournament,
            1,
            '1. Runde',
            new \DateTimeImmutable('2026-10-05'),
            new \DateTimeImmutable('2026-10-09'),
        );
        save($round);
        $group = new TournamentGroup($round, CategoryFactory::createOne(['competition' => $tournament]), 'Gruppe 1');
        $group->markEntered(refresh($account), new \DateTimeImmutable());
        save($group);
        $this->client->request('GET', sprintf('/player/%s/career', $fixture->home[2]->id->toRfc4122()));
        self::assertSelectorTextContains('section.career-stats', '2 Resultate erfasst');

        // Captain of the team as well, linking to the latest team.
        $team = refresh($fixture->match)->homeTeam;
        $captain = refresh($fixture->home[2])->person;
        self::assertNotNull($team);
        flush_after(static fn() => $team->changeContact($captain, $team->venue));
        $this->client->request('GET', sprintf('/player/%s/career', $fixture->home[2]->id->toRfc4122()));
        self::assertSelectorTextContains('section.career-stats', '1× Captain');
        self::assertSelectorTextContains('section.career-stats', '2 Resultate erfasst');
        self::assertSelectorExists(sprintf('section.career-stats a[href="/team/%s"]', $team->id->toRfc4122()));
        self::assertSelectorTextNotContains('section.career-stats', 'Überblick', 'no games');
    }

    #[Test]
    public function clubPageShowsVenuesTeamsAndPlayersButContactsOnlyWhenLoggedIn(): void
    {
        $fixture = new MatchFixture();
        $club = $fixture->match->homeTeam?->club;
        \assert($club instanceof Club, description: 'home team with club');
        $chef = PersonFactory::createOne(['firstName' => 'Clara', 'lastName' => 'Chef']);
        $chef->changeContact('clara@example.com', '079 123 45 67');
        save($chef);
        AppUserFactory::new()->adminOf($club)->create(['person' => $chef]);

        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', '/region/zh');
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        $this->client->enableProfiler();
        $this->client->click($crawler->selectLink($club->name)->link());

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('main', 'Clara Chef');
        self::assertSelectorTextNotContains('main', 'clara@example.com');
        self::assertSelectorTextContains('main', 'Kontaktdaten sind nach dem Anmelden sichtbar.');
        self::assertSelectorTextContains('#venue-' . ($fixture->match->venue?->id->toRfc4122() ?? ''), 'Halle Heim');
        self::assertSelectorExists(sprintf('main a[href="/team/%s"]', self::leagueTeamId('Heim', 1)));
        self::assertSelectorExists(sprintf(
            'main a[href="/player/%s?season=zh-2027-28"]',
            $fixture->home[0]->id->toRfc4122(),
        ));

        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', '/club/' . $club->slug);
        self::assertSelectorExists('main a[href="mailto:clara@example.com"]');
        self::assertSelectorExists('main a[href="tel:0791234567"]');

        // The match page's venue leads to the venue on the club page.
        $this->client->request('GET', '/match/' . $fixture->match->id->toRfc4122());
        self::assertSelectorExists(sprintf(
            '.match-meta a[href="/club/%s#venue-%s"]',
            $club->slug,
            $fixture->match->venue?->id->toRfc4122(),
        ));
    }

    #[Test]
    public function clubPageGroupsTeamsByCompetition(): void
    {
        $fixture = new MatchFixture();
        $league = $fixture->match->homeTeam;
        \assert($league instanceof Team, description: 'home team');
        $cup = CompetitionFactory::new()->cup()->create(['season' => $league->competition->season]);
        $category = CategoryFactory::createOne(['competition' => $cup, 'name' => 'Kategorie A']);
        $cupTeam = TeamFactory::createOne([
            'competition' => $cup,
            'club' => $league->club,
            'number' => 1,
        ]);
        $cupTeam->replacePlayers([$fixture->home[0], $fixture->home[1]]);
        $cupTeam->assignTo($category, null);
        save($cupTeam);

        $this->client->request('GET', '/club/' . $league->club->slug);

        // One heading per competition, followed by the competition's team cards
        $crawler = $this->client->getCrawler();
        self::assertSame(
            ['Mannschaftsmeisterschaft', 'Mannschaftscup'],
            $crawler->filter('.club-season-part h4')->each(static fn($heading): string => $heading->text()),
        );
        $groups = $crawler->filter('.club-season-part h4 + .season-cards');
        self::assertCount(2, $groups);
        self::assertCount(1, $groups->eq(0)->filter('.season-card'));
        $heim = sprintf('a[href="/team/%s"]', self::leagueTeamId('Heim', 1));
        self::assertCount(1, $groups->eq(0)->filter($heim));
        // "1. Mannschaft" (the club is the page's); no placement before the first match.
        self::assertSame('1. Mannschaft', trim($groups->eq(0)->filter($heim)->text()));
        self::assertCount(0, $crawler->filter('.team-card__placement'));
        // The group link leads to the team's row in the standings (highlighted as :target).
        self::assertCount(
            1,
            $groups->eq(0)->filter(sprintf(
                'a[href="/group/%s#team-%s"]',
                $league->group?->id->toRfc4122(),
                $league->id->toRfc4122(),
            )),
        );
        // The team on the cup page: its row in the team list before the draw, its bracket line afterwards.
        self::assertCount(
            1,
            $groups->eq(1)->filter(sprintf(
                'a[href="/cup/%s#team-%s"]',
                $cup->id->toRfc4122(),
                $cupTeam->id->toRfc4122(),
            )),
        );
        self::assertStringContainsString('Heim1 Spieler, Heim2 Spieler', $groups->eq(1)->text());

        // Placements: the league rank once played, the cup placement after the final.
        $fixture->match->forfeit(Forfeit::Away);
        $guest = TeamFactory::createOne(['competition' => $cup, 'number' => 9]);
        $guest->assignTo($category, null);
        $final = new TeamMatch($cup, $cupTeam, $guest);
        $final->placeInBracket($category, 1, 0);
        $final->forfeit(Forfeit::Away);
        save($guest);
        save($final);

        $crawler = $this->client->request('GET', '/club/' . $league->club->slug);
        $groups = $crawler->filter('.club-season-part h4 + .season-cards');
        self::assertSame('1.', trim($groups->eq(0)->filter('.team-card__placement [aria-hidden]')->text()));
        self::assertStringContainsString(
            '1. Rang in',
            (string) $groups->eq(0)->filter('.team-card__placement')->attr('title'),
        );
        self::assertSame('1.', trim($groups->eq(1)->filter('.team-card__placement [aria-hidden]')->text()));
        self::assertSame('1. Platz im Cup', $groups->eq(1)->filter('.team-card__placement')->attr('title'));

        $this->client->request('GET', sprintf('/cup/%s', $cup->id->toRfc4122()));
        self::assertSelectorTextContains(sprintf('tr#team-%s', $cupTeam->id->toRfc4122()), 'Heim 1');
    }

    #[Test]
    public function clubPlayersShowLeagueCupAndTournamentInSeparateColumns(): void
    {
        $fixture = new MatchFixture();
        $league = $fixture->match->homeTeam;
        \assert($league instanceof Team, description: 'home team');
        $season = $fixture->match->competition->season;
        [$first, $second] = $fixture->home;

        $cup = TeamFactory::createOne([
            'competition' => CompetitionFactory::new()->cup()->create(['season' => $season]),
            'club' => $league->club,
            'number' => 1,
        ]);
        $cup->replacePlayers([$first, $second]);
        save($cup);

        $tournament = CompetitionFactory::new()->tournament()->create(['season' => $season]);
        $category = CategoryFactory::createOne(['competition' => $tournament, 'name' => 'Kategorie 2']);
        $entry = new TournamentEntry($tournament, $first, new \DateTimeImmutable(), null);
        $entry->assignCategory($category, CategoryAssignment::Automatic);
        save($entry);
        save(new TournamentEntry($tournament, $second, new \DateTimeImmutable(), null));

        $crawler = $this->client->request('GET', '/club/' . $league->club->slug);

        $table = $crawler->filter('.club-season-part table');
        self::assertSame(['Meisterschaft', 'Cup', 'RLT'], array_slice($table
            ->filter('thead th')
            ->each(static fn($th): string => trim($th->text())), offset: 3));
        $row = $table->filter('tbody tr')->reduce(static fn($tr): bool => str_contains($tr->text(), 'Spieler, Heim1'));
        $cells = $row->filter('td')->each(static fn($td): string => trim($td->text()));
        self::assertSame(['Heim 1', 'Heim 1', 'Kategorie 2'], array_slice($cells, offset: 3));
        self::assertCount(
            1,
            $row->filter(sprintf(
                'td a[href="/tournament/%s/category/%s"]',
                $tournament->id->toRfc4122(),
                $category->id->toRfc4122(),
            )),
        );
        $unassigned = $table
            ->filter('tbody tr')
            ->reduce(static fn($tr): bool => str_contains($tr->text(), 'Spieler, Heim2'));
        self::assertSame('angemeldet', trim($unassigned->filter('td')->eq(5)->text()), 'entry without category');
    }

    #[Test]
    public function clubPageListsPlayersStrongestFirstWithTheClassificationInTheFirstColumn(): void
    {
        $fixture = new MatchFixture();
        $club = $fixture->match->homeTeam?->club;
        \assert($club instanceof Club, description: 'home team with club');
        $season = $fixture->match->competition->season;
        $strong = PlayerRegistrationFactory::createOne([
            'club' => $club,
            'season' => $season,
            'player' => PlayerFactory::new(['person' => PersonFactory::new([
                'firstName' => 'Zora',
                'lastName' => 'Stark',
            ])]),
        ])->player;
        ClassificationFactory::createOne([
            'player' => $strong,
            'season' => $season,
            'value' => 9,
            'validFrom' => new \DateTimeImmutable('2027-08-01'),
        ]);
        PlayerRegistrationFactory::createOne([
            'club' => $club,
            'season' => $season,
            'player' => PlayerFactory::new(['person' => PersonFactory::new([
                'firstName' => 'Anna',
                'lastName' => 'Neu',
            ])]),
        ]);

        $crawler = $this->client->request('GET', '/club/' . $club->slug);

        $rows = $crawler
            ->filter('.club-season-part table tbody tr')
            ->each(static fn($row): array => [
                trim($row->filter('td')->eq(0)->text()),
                trim($row->filter('td')->eq(1)->text()),
            ]);
        self::assertSame(['9', 'Stark, Zora'], $rows[0], 'strongest first, classification in the first column');
        self::assertSame(['5', 'Spieler, Heim1'], $rows[1], 'equal classification: by name');
        self::assertSame(['–', 'Neu, Anna'], end($rows), 'without classification last');
    }

    #[Test]
    public function clubPageShowsHallTimes(): void
    {
        $club = ClubFactory::createOne(['slug' => 'muster']);
        VenueFactory::new()->withHallTimes()->create([
            'club' => $club,
            'name' => 'Halle Voll',
            'defaultStartTime' => new \DateTimeImmutable('20:00'),
        ]);
        VenueFactory::new()->withHallTimes(closesAt: null)->create([
            'club' => $club,
            'name' => 'Halle Offen',
            'defaultStartTime' => new \DateTimeImmutable('19:30'),
        ]);

        $this->client->request('GET', '/club/muster');

        self::assertSelectorTextContains('main', 'Halle offen 19:30–22:00 Uhr');
        self::assertSelectorTextContains('main', 'Halle offen ab 19:00 Uhr');
    }

    #[Test]
    public function clubPageSeasonSelector(): void
    {
        $fixture = new MatchFixture();
        $club = $fixture->match->homeTeam?->club;
        \assert($club instanceof Club, description: 'home team with club');
        SeasonFactory::new()->forYear(2026)->create();

        $this->client->request('GET', '/club/' . $club->slug . '?season=zh-2026-27');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Saison 2026/27');
        self::assertSelectorTextContains('main', 'Keine Mannschaften gemeldet.');

        $this->client->request('GET', '/club/' . $club->slug . '?season=1999-00');
        self::assertResponseStatusCodeSame(404);

        // The history across all seasons, after the season tabs
        $this->client->request('GET', '/club/' . $club->slug);
        $this->client->clickLink('Geschichte');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.pills a[aria-current="page"].pills__career');
        self::assertSelectorTextContains('main', 'Noch keine Titel.');
        self::assertSelectorTextContains('table.club-history', '1. Mannschaft');
    }

    #[Test]
    public function eloRankingOfTheActivePlayers(): void
    {
        $fixture = new MatchFixture();
        $this->enterResult($fixture);

        $this->client->request('GET', '/');
        // "Spieler" in the main navigation (not the player links of the page)
        $crawler = $this->client->click(
            $this->client->getCrawler()->filter('nav.site-nav')->selectLink('Spieler')->link(),
        );
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Elo-Rangliste');
        $rows = $crawler->filter('table.ranking-table tbody tr');
        self::assertCount(6, $rows);
        self::assertSame('1', $rows->eq(0)->filter('td')->first()->text());
        self::assertSelectorExists(sprintf(
            'table.ranking-table a[href="/player/%s/career"]',
            $fixture->home[0]->id->toRfc4122(),
        ));

        $crawler = $this->client->request('GET', '/players?club=gast');
        self::assertCount(3, $crawler->filter('table.ranking-table tbody tr'));
        $crawler = $this->client->request('GET', '/players?name=heim1');
        self::assertCount(1, $crawler->filter('table.ranking-table tbody tr'));
        self::assertSelectorTextContains('table.ranking-table tbody', 'Spieler, Heim1');

        // The help page, linked from the ranking (and the career page)
        $this->client->clickLink('So funktioniert der Elo');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'So funktioniert der Elo');
        self::assertSelectorTextContains('table.help-table', '91');
        self::assertSelectorTextContains('main', 'Elo-Bereiche 2027/28');
        self::assertSelectorTextContains('main', '930–989');

        // Sorted by singles: everybody played 3
        $this->client->request('GET', '/players?sort=singles');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('table.ranking-table th a[aria-current]');
        $this->client->request('GET', '/players?sort=nonsense');
        self::assertResponseStatusCodeSame(422);
    }

    #[Test]
    public function inactivePlayersOnlyOnRequest(): void
    {
        SeasonFactory::new()->forYear(2027)->current()->create();
        SeasonFactory::new()->forYear(2026)->create();
        $fixture = new MatchFixture(season: SeasonFactory::new()->forYear(2024)->create());
        $this->enterResult($fixture);

        $this->client->request('GET', '/players');
        self::assertSelectorTextContains('main', 'Keine Spieler gefunden.');

        $crawler = $this->client->request('GET', '/players?inactive=1');
        $rows = $crawler->filter('table.ranking-table tbody tr.ranking-table__inactive');
        self::assertCount(6, $rows);
        self::assertSame('–', $rows->eq(0)->filter('td')->first()->text(), 'no rank');
    }

    #[Test]
    public function playersOfARegionWithoutRecentSeasonsAreInactive(): void
    {
        // The region's newest season started more than two years ago: not current anymore, whatever its own seasons.
        SeasonFactory::new()->forYear(2027)->current()->create();
        $region = RegionFactory::createOne(['name' => 'Bern', 'shortName' => 'BE', 'slug' => 'bern']);
        $fixture = new MatchFixture(season: SeasonFactory::new()->forYear(2024)->create(['region' => $region]));
        $this->enterResult($fixture);

        $this->client->request('GET', '/players');
        self::assertSelectorTextContains('main', 'Keine Spieler gefunden.');

        $this->client->request('GET', '/players?inactive=1');
        self::assertSelectorCount(6, 'table.ranking-table tbody tr.ranking-table__inactive');
    }

    private function enterResult(MatchFixture $fixture): void
    {
        $games = [];

        // Home wins 7:3: A-X, C-Z, doubles and four more; Heim1 (A) loses A-Z (5).
        foreach (MatchFormat::League3v3->games() as $definition) {
            $games[$definition->number] = in_array($definition->number, [5, 6, 8], strict: true)
                ? GameResult::fromSetCount(1, 3, 3)
                : GameResult::fromSetCount(3, 1, 3);
        }

        $reporter = self::getContainer()->get(MatchReporter::class);
        \assert($reporter instanceof MatchReporter, description: 'match reporter service');
        $lineup = array_combine(['A', 'B', 'C', 'X', 'Y', 'Z'], [...$fixture->home, ...$fixture->away]);
        $doubles = ['home' => [$fixture->home[0], $fixture->home[1]], 'away' => [$fixture->away[0], $fixture->away[1]]];
        flush_after(static fn() => $reporter->enter($fixture->match, new MatchReport($lineup, $doubles, $games), null));
    }
}
