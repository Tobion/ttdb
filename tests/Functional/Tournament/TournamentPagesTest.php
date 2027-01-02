<?php

declare(strict_types=1);

namespace App\Tests\Functional\Tournament;

use App\Domain\Match\GameResult;
use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\GameOrder;
use App\Domain\Tournament\TournamentDraw;
use App\Domain\Tournament\TournamentImpossible;
use App\Domain\Tournament\TournamentRegistration;
use App\Domain\Tournament\TournamentRule;
use App\Entity\Category;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use App\Factory\AppUserFactory;
use App\Factory\ClassificationFactory;
use App\Factory\VenueFactory;
use App\Repository\TournamentEntryRepository;
use App\Repository\TournamentGroupRepository;
use App\Tests\Functional\Match\MatchFixture;
use App\Tests\Support\NoMissingTranslationsTrait;
use App\Tests\Support\TournamentFixture;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

#[ResetDatabase]
final class TournamentPagesTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;
    private TournamentFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-09-01 10:00');
        $this->client = static::createClient();
        $this->fixture = new TournamentFixture([
            'Alpha' => [9, 8, 5],
            'Beta' => [7, 6, 4],
        ]);
    }

    #[Test]
    public function clubAdminRegistersAndWithdrawsPlayers(): void
    {
        // Another club's entry (must not count for Alpha in the overview)
        $this->service(TournamentRegistration::class)->register(
            $this->fixture->tournament,
            $this->fixture->clubs['Beta'],
            [$this->fixture->players['Beta 1']],
            $this->fixture->admins['Beta'],
        );
        $this->service(EntityManagerInterface::class)->flush();

        $this->client->loginUser($this->fixture->admins['Alpha']);
        $this->client->enableProfiler();
        $this->client->request('GET', '/club-admin/alpha/tournaments');
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);

        $form = $this->client->getCrawler()->selectButton('Anmelden')->form();
        $wanted = [
            $this->fixture->players['Alpha 1']->id->toRfc4122(),
            $this->fixture->players['Alpha 3']->id->toRfc4122(),
        ];

        $checkboxes = $form->get('players');
        \assert(is_array($checkboxes), description: 'several checkboxes');

        foreach ($checkboxes as $checkbox) {
            \assert($checkbox instanceof ChoiceFormField, description: 'checkbox');

            if (in_array($checkbox->availableOptionValues()[0] ?? '', $wanted, strict: true)) {
                $checkbox->tick();
            }
        }

        $this->client->submit($form);
        $this->client->followRedirect();

        self::assertSelectorTextContains('main', '2 Spieler angemeldet.');
        self::assertSelectorTextContains('main table', 'Kategorie 1');
        self::assertSame(3, repository(TournamentEntry::class)->count());

        $this->client->submit($this->client->getCrawler()->filter('main form[action$="/withdraw"]')->form());
        $this->client->followRedirect();
        self::assertSame(2, repository(TournamentEntry::class)->count());

        // The overview counts the club's tournament entries
        $this->client->request('GET', '/club-admin/alpha');
        self::assertSelectorTextContains('.stat-cards', sprintf(
            'Turniere %s: 1 angemeldet',
            $this->fixture->tournament->name,
        ));
    }

    #[Test]
    public function afterTheDeadlineOnlyTheTkRegistersPlayers(): void
    {
        $tournament = $this->fixture->tournament;
        $tournament->changeTournamentSettings(
            $tournament->tournamentRule ?? TournamentRule::SffsRanking,
            new \DateTimeImmutable('2027-08-31'),
        );
        $this->service(EntityManagerInterface::class)->flush();

        $this->client->loginUser($this->fixture->admins['Alpha']);
        $this->client->request('GET', '/club-admin/alpha/tournaments');
        self::assertSelectorTextContains('main', 'Die Anmeldung ist geschlossen.');
        self::assertSelectorNotExists('main form[action$="/register"]');

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->enableProfiler();
        $this->client->request('GET', '/club-admin/alpha/tournaments');
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('main', 'Als TK kannst du weiterhin Spieler an- und abmelden.');

        $form = $this->client->getCrawler()->selectButton('Anmelden')->form();
        $checkboxes = $form->get('players');
        \assert(is_array($checkboxes), description: 'several checkboxes');
        $first = $checkboxes[0];
        \assert($first instanceof ChoiceFormField, description: 'checkbox');
        $first->tick();
        $this->client->submit($form);

        // Back on the page of the tournament's season.
        self::assertResponseRedirects(sprintf('/club-admin/alpha/tournaments?season=%s', $tournament->season->slug));
        self::assertSame(1, repository(TournamentEntry::class)->count());
    }

    #[Test]
    public function tkAssignsCategoriesDrawsAndPublishesARound(): void
    {
        $this->registerAll();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $id = $this->fixture->tournament->id->toRfc4122();

        $this->client->enableProfiler();
        $this->client->request('GET', sprintf('/admin/competition/%s/entries', $id));
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('body', 'Kategorien nach Klassierung zuteilen');

        $round = $this->fixture->rounds[1]->id->toRfc4122();
        $category = $this->fixture->categories[1]->id->toRfc4122();
        $this->client->request('GET', sprintf('/admin/tournament-round/%s/draw?category=%s', $round, $category));
        $this->client->submitForm('Gruppen vorschlagen');
        $this->client->enableProfiler();
        $this->client->followRedirect();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('body', 'Gruppe 1');

        // Not public yet
        $group = $this->roundGroups()[0];
        $this->client->request('GET', '/tournament-group/' . $group->id->toRfc4122());
        self::assertResponseIsSuccessful();

        // Undated groups cannot be published
        $drawUrl = sprintf('/admin/tournament-round/%s/draw?category=%s', $round, $category);
        $this->client->request('GET', $drawUrl);
        $this->client->submitForm('Veröffentlichen');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Jede Gruppe braucht ein Datum');
        self::assertFalse(refresh($group)->isPublished());

        foreach ($this->roundGroups() as $index => $dated) {
            $crawler = $this->client->request('GET', $drawUrl);
            $form = $crawler->filter(sprintf('#at-%s', $dated->id->toRfc4122()))->closest('form')?->form();
            \assert(null !== $form, description: 'schedule form');
            $form['name'] = 'Halle ' . ($index + 1);
            $form['scheduled_at'] = sprintf('2027-09-%02dT19:30', 21 + $index);
            $this->client->submit($form);
        }

        $this->client->request('GET', $drawUrl);
        $this->client->submitForm('Veröffentlichen');
        self::assertTrue(refresh($group)->isPublished());
        self::assertSame('2027-09-21', $group->scheduledAt?->format('Y-m-d'));
        self::assertSame('Halle 1', $group->name);

        // A name is needed
        $form = $this->client
            ->request('GET', $drawUrl)
            ->filter('#name-' . $group->id->toRfc4122())
            ->closest('form')
            ?->form();
        \assert(null !== $form, description: 'schedule form');
        $form['name'] = ' ';
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Eine Gruppe braucht einen Namen');
        self::assertSame('Halle 1', refresh($group)->name);
    }

    #[Test]
    public function tkDeletesADraftGroup(): void
    {
        $this->registerAll();
        $round = $this->fixture->rounds[1];
        $category = $this->fixture->categories[1];
        $this->service(TournamentDraw::class)->propose($round, $category);
        self::assertCount(1, $this->roundGroups());

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $drawUrl = sprintf(
            '/admin/tournament-round/%s/draw?category=%s',
            $round->id->toRfc4122(),
            $category->id->toRfc4122(),
        );
        $this->client->request('GET', $drawUrl);
        $this->client->submitForm('Gruppe löschen');
        $this->client->enableProfiler();
        $this->client->followRedirect();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('.alert-success', 'Gruppe gelöscht');
        self::assertSelectorTextContains('body', 'Ohne Gruppe in dieser Runde');
        self::assertCount(0, $this->roundGroups());

        // Published groups stay
        $this->client->submitForm('Gruppen vorschlagen');
        $this->publish($round, $category);
        $this->service(EntityManagerInterface::class)->flush();
        $this->client->request('GET', $drawUrl);
        self::assertSelectorTextNotContains('body', 'Gruppe löschen');
    }

    #[Test]
    public function draftGroupsAreHiddenAndResultsAreEnteredLikeInTheLeague(): void
    {
        $this->registerAll();
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();
        $group = $this->roundGroups()[0];
        $url = '/tournament-group/' . $group->id->toRfc4122();

        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(404, 'draft');

        $this->publish($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();

        $this->client->enableProfiler();
        $this->client->request('GET', '/tournament/' . $this->fixture->tournament->id->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('.season-cards', '5 Spieler', 'category 1: classifications 9, 8, 7, 6, 5');
        $this->client->enableProfiler();
        $this->client->clickLink('Kategorie 1');
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorExists(sprintf('a[href="%s"]', $url));
        self::assertLessThan(20, $this->queryCount(), 'groups, games and clubs are loaded in batches');

        $this->client->enableProfiler();
        $this->client->request('GET', $url);
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextSame('main h2', 'Spieler');
        self::assertSelectorTextContains('main', 'Noch keine Resultate erfasst.');
        self::assertSelectorNotExists('main table td.numeric:contains("*")');

        self::assertSelectorTextContains('main', 'Melde dich an, um Resultate zu erfassen.');
        $this->client->clickLink('Melde dich an');
        self::assertResponseRedirects('/login');

        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $url);
        self::assertSelectorTextSame('main .actions a', 'Resultate erfassen');
        self::assertSelectorTextNotContains('main', 'Melde dich an');
        $this->client->enableProfiler();
        $this->client->request('GET', $url . '/edit');
        self::assertNoMissingTranslations($this->client);
        // 5 players (category 1): 10 games; the first is entered, the others stay open
        $this->client->submitForm('Resultate speichern', [
            'group_result[games][1][set1]' => '5',
            'group_result[games][1][set2]' => '7',
            'group_result[games][1][set3]' => '9',
        ]);
        self::assertResponseRedirects($url);
        self::assertCount(1, refresh($group)->games);

        $this->client->enableProfiler();
        $this->client->request('GET', $url);
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('main', 'Vorläufige Tabelle');
        self::assertSelectorTextContains('main .actions a', 'Bearbeiten (bis ', 'results entered: with the deadline');
        self::assertSelectorTextContains('main table thead', 'Bälle', 'set scores entered');
        // Rows of the table highlight the player's games (tournament_group_controller.js)
        $first = $group->atPosition(1)->id->toRfc4122();
        self::assertSelectorExists('[data-controller="tournament-group"]');
        self::assertSelectorExists(sprintf('tr[data-tournament-group-target="player"][data-entry="%s"]', $first));
        self::assertSelectorCount(
            4,
            sprintf('tr[data-tournament-group-target="game"][data-entries*="%s"]', $first),
            '5 players: 4 games each',
        );
        self::assertSelectorTextNotContains('main', 'Los', 'no lot remark while games are open');
        self::assertSelectorTextContains('main', '11:5, 11:7, 11:9');

        // Anonymous visitors are asked to sign in while games are open
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $url);
        self::assertSelectorTextContains('main', 'Vorläufige Tabelle');
        self::assertSelectorTextContains('main', 'Melde dich an, um Resultate zu erfassen.');
        $this->client->loginUser($this->fixture->reporter());

        // Live entry (before the date): any user changes the entered game too; only the TK sees and sets statuses
        $this->client->request('GET', $url . '/edit');
        self::assertSelectorExists('input[name="group_result[games][1][set1]"]:not([disabled])');
        self::assertSelectorNotExists('select[name^="group_result[statuses]"]', 'Statuses only for the TK');
        self::assertSelectorTextNotContains('main', 'Status der Spieler');

        // The TK page on its own: evening, venue, group leader and statuses.
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->enableProfiler();
        $this->client->request('GET', $url . '/manage');
        self::assertNoMissingTranslations($this->client);
        $venue = VenueFactory::createOne(['name' => 'Halle Süd']);
        $this->client->request('GET', $url . '/manage');
        $this->client->submitForm('TK-Änderungen speichern', [
            'group_admin[name]' => 'Gruppe Süd',
            'group_admin[scheduledAt]' => '2027-09-28T20:00',
            'group_admin[venue]' => $venue->id->toRfc4122(),
            'group_admin[leader]' => $group->atPosition(1)->id->toRfc4122(),
            'group_admin[statuses][' . $group->atPosition(3)->id->toRfc4122() . ']' => EntryStatus::Excused->value,
        ]);
        self::assertResponseRedirects($url);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Die Änderungen wurden gespeichert.');
        self::assertSelectorTextSame('h1', 'Gruppe Süd');
        self::assertSelectorTextContains('main', 'Dienstag, 28.09.2027, 20:00 Uhr');
        self::assertSelectorTextContains('.match-venue', 'Halle Süd');
        self::assertSelectorTextContains('main', 'Gruppenchef: ' . $group->atPosition(1)->player->person->fullName);
        self::assertSelectorTextContains('main', 'Geändert von');
        $this->client->request('GET', $url . '/manage');
        $this->client->submitForm('TK-Änderungen speichern', [
            'group_admin[name]' => '',
            'group_admin[scheduledAt]' => '',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#group_admin_name[aria-invalid="true"]');
        self::assertSelectorTextContains('form[name="group_admin"]', 'Eine veröffentlichte Gruppe braucht ein Datum.');

        $this->client->request('GET', $url . '/edit');
        $fields = [];

        foreach (range(2, 10) as $number) {
            $fields[sprintf('group_result[games][%d][setScore]', $number)] = '3:1';
        }

        $this->client->submitForm('Resultate speichern', $fields);
        self::assertResponseRedirects($url);
        $this->client->followRedirect();
        self::assertSelectorNotExists('main .hint:contains("Vorläufige")');
        self::assertSelectorTextContains('main', 'entschuldigt');
        self::assertSelectorExists('tr.annulled');
        // Club and balls are marked to be hidden on phones (app.css: .tournament-table).
        self::assertSelectorExists('table.tournament-table td.tournament-table__club');
        self::assertSelectorExists('table.tournament-table th.tournament-table__balls');
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', $url);
        self::assertSelectorTextNotContains('main', 'Melde dich an', 'all games entered');

        // Round 1 complete, rounds 2 and 3 not played: the ranking marks no finalists yet
        $this->client->request('GET', sprintf(
            '/tournament/%s/category/%s',
            $this->fixture->tournament->id->toRfc4122(),
            $this->fixture->categories[1]->id->toRfc4122(),
        ));
        self::assertSelectorExists('main table tbody tr');
        self::assertSelectorNotExists('tr.qualified');
        // The club column is marked to be hidden on phones (app.css: .tournament-table).
        self::assertSelectorExists('table.tournament-table td.tournament-table__club');
        // The sets open the set difference (and the balls where entered: here set counts only).
        $details = $this->client->getCrawler()->filter('table.tournament-table td [popover]')->first();
        self::assertMatchesRegularExpression('/^Sätze \d+:\d+ \([+−±]\d+\)$/u', $details->text());
        self::assertSelectorExists(sprintf('table.tournament-table button[popovertarget="%s"]', $details->attr('id')));
    }

    #[Test]
    public function playersAreShownWithTheirClassificationOnTheDayOfTheGroup(): void
    {
        $this->registerAll();
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();

        // Alpha 1 starts with 9, has 10 on the day of the group (20.09.) and 11 afterwards.
        foreach (['2027-09-10' => 10, '2027-10-01' => 11] as $day => $value) {
            ClassificationFactory::createOne([
                'player' => $this->fixture->players['Alpha 1'],
                'season' => $this->fixture->season,
                'value' => $value,
                'validFrom' => new \DateTimeImmutable($day),
                'setAt' => new \DateTimeImmutable($day),
            ]);
        }

        $url = '/tournament-group/' . $this->roundGroups()[0]->id->toRfc4122();
        $badge = ':contains("Alpha, 1") .badge--classification';

        // A draft without date: today's classification
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $url);
        self::assertSelectorTextSame('.club-teams li' . $badge, '9');

        $this->publish($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();
        self::mockTime('2027-10-15 10:00');

        $this->client->request('GET', $url);
        self::assertSelectorCount(5, '.club-teams .badge--classification');
        self::assertSelectorTextSame('.club-teams li' . $badge, '10');

        $this->client->request('GET', $url . '/edit');
        $this->client->submitForm('Resultate speichern', ['group_result[games][1][setScore]' => '3:1']);
        $this->client->followRedirect();
        self::assertSelectorCount(5, 'tr[data-tournament-group-target="player"] .badge--classification');
        self::assertSelectorTextSame('tr[data-tournament-group-target="player"]' . $badge, '10');
    }

    #[Test]
    public function gamesAreListedInPlayingOrderWithTheirOwnResults(): void
    {
        $this->registerAll();
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->publish($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();
        $group = $this->roundGroups()[0];
        $url = '/tournament-group/' . $group->id->toRfc4122();

        // Game number 1 is the pairing of positions 1 and 4 (Alpha 1 – Beta 2), wherever it is listed.
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $url . '/edit');
        self::assertSelectorTextSame('table.games tbody .games__pass', '1. Durchgang');
        self::assertSelectorTextContains('table.games tbody tr:nth-child(1) th', 'Alpha', 'same order in the form');
        $this->client->submitForm('Resultate speichern', ['group_result[games][1][setScore]' => '3:1']);
        $crawler = $this->client->followRedirect();

        $rows = $crawler
            ->filter('table.games tr[data-tournament-group-target="game"]')
            ->each(static fn(Crawler $row): array => $row->filter('td')->each(
                static fn(Crawler $cell): string => $cell->text(),
            ));
        self::assertSame(
            range(1, 10),
            array_map(static fn(array $row): int => (int) preg_replace('/^\d+\. Durchgang/', '', $row[0]), $rows),
        );
        self::assertSame(
            ['1. Durchgang', '2. Durchgang', '3. Durchgang', '4. Durchgang', '5. Durchgang'],
            $crawler->filter('table.games .games__pass')->each(static fn(Crawler $cell): string => $cell->text()),
            'two games per pass, one player sits out',
        );
        $club = static fn(string $player): string => explode(',', $player)[0];
        self::assertSame(
            [true, true, true, false, true, false, false, false, false, false],
            array_map(static fn(array $row): bool => $club($row[1]) === $club($row[2]), $rows),
            'the three Alpha games one per pass (the Beta game alongside the first), each first in its pass',
        );
        $entered = array_values(array_filter($rows, static fn(array $row): bool => '–' !== $row[3]));
        self::assertCount(1, $entered);
        self::assertEqualsCanonicalizing(['Alpha, 1', 'Beta, 2'], [$entered[0][1], $entered[0][2]]);
    }

    #[Test]
    public function aGroupWithMissingResultsHasASheetToPrint(): void
    {
        $this->registerAll();
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();
        $url = '/tournament-group/' . $this->roundGroups()[0]->id->toRfc4122();

        $this->client->request('GET', $url . '/scoresheet.pdf');
        self::assertResponseStatusCodeSame(404, 'draft');

        $this->publish($this->fixture->rounds[1], $this->fixture->categories[1]);
        $group = $this->roundGroups()[0];
        $venue = VenueFactory::createOne(['name' => 'Halle Nord']);
        $group->schedule($group->scheduledAt, $venue, null);
        $this->service(EntityManagerInterface::class)->flush();

        $this->client->request('GET', $url);
        self::assertSelectorTextContains('.match-venue', 'Halle Nord, ' . ($venue->address->street ?? ''));
        self::assertSelectorExists('.match-venue a[href*="#venue-"]', 'the name links to the venue');
        self::assertSelectorExists('.match-venue a.map-link', 'the way there before the date');
        $this->client->clickLink('Matchblatt drucken (PDF)');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());

        // The button stays while games are missing; once all are entered it is gone, the sheet stays available.
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $url . '/edit');
        $this->client->submitForm('Resultate speichern', ['group_result[games][1][setScore]' => '3:1']);
        $this->client->followRedirect();
        self::assertSelectorExists('a[href$="/scoresheet.pdf"]');

        $this->client->request('GET', $url . '/edit');
        $this->client->submitForm(
            'Resultate speichern',
            array_merge(...array_map(
                static fn(int $number): array => [sprintf('group_result[games][%d][setScore]', $number) => '3:1'],
                range(2, 10),
            )),
        );
        $this->client->followRedirect();
        self::assertSelectorNotExists('a[href$="/scoresheet.pdf"]');
        self::mockTime('2028-07-01 12:00');
        $this->client->request('GET', $url);
        self::assertSelectorTextContains('.match-venue', 'Halle Nord, ' . ($venue->address->street ?? ''));
        self::assertSelectorNotExists('.match-venue a.map-link', 'no way there after the date');
        $this->client->request('GET', $url . '/scoresheet.pdf');
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function theTkTakesBackAnEnteredGameByEmptyingIt(): void
    {
        $this->registerAll();
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->publish($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();
        $url = '/tournament-group/' . $this->roundGroups()[0]->id->toRfc4122();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->client->request('GET', $url . '/edit');
        $this->client->submitForm('Resultate speichern', [
            'group_result[games][1][outcome]' => 'walkover_home',
            'group_result[games][2][outcome]' => 'not_played',
            'group_result[games][3][setScore]' => '3:1',
        ]);
        $this->client->followRedirect();
        self::assertSame(3, $this->gamesOfFirstGroup());

        $this->client->request('GET', $url . '/edit');
        $this->client->submitForm('Resultate speichern', [
            'group_result[games][1][outcome]' => '',
            'group_result[games][2][outcome]' => '',
            'group_result[games][3][setScore]' => '',
        ]);
        $this->client->followRedirect();
        self::assertSame(0, $this->gamesOfFirstGroup(), 'walkover, not played and the set result taken back');
        self::assertSelectorTextContains('main', 'Noch keine Resultate erfasst.');
    }

    #[Test]
    public function missingResultsOfAPastSeasonAreOnlyEnteredByTheTk(): void
    {
        $this->registerAll();
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->publish($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();
        $url = '/tournament-group/' . $this->roundGroups()[0]->id->toRfc4122();

        // The last day of the season still counts.
        $lastDay = $this->fixture->season->endsOn;
        self::mockTime($lastDay->format('Y-m-d') . ' 23:00');
        $this->client->request('GET', $url);
        self::assertSelectorTextContains('main', 'Melde dich an');

        self::mockTime($lastDay->modify('+1 day')->format('Y-m-d') . ' 00:00');
        $this->client->request('GET', $url);
        self::assertSelectorTextContains('main', 'Noch keine Resultate erfasst.');
        self::assertSelectorTextNotContains('main', 'Melde dich an');

        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $url);
        self::assertSelectorNotExists('main .actions a[href$="/edit"]');
        $this->client->request('GET', $url . '/edit');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $url);
        $this->client->clickLink('Resultate erfassen');
        $this->client->submitForm('Resultate speichern', ['group_result[games][1][setScore]' => '3:1']);
        self::assertResponseRedirects($url);
    }

    #[Test]
    public function withSetCountsOnlyTheBallColumnIsLeftOut(): void
    {
        $this->registerAll();
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->publish($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();
        $url = '/tournament-group/' . $this->roundGroups()[0]->id->toRfc4122();

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $url . '/edit');
        $this->client->submitForm('Resultate speichern', array_combine(
            array_map(
                static fn(int $number): string => sprintf('group_result[games][%d][setScore]', $number),
                range(1, 10),
            ),
            array_fill(0, 10, '3:1'),
        ));
        $this->client->followRedirect();

        self::assertSelectorTextContains('main table thead', 'Sätze');
        self::assertSelectorTextNotContains('main table thead', 'Bälle');
        self::assertSelectorExists('main table thead abbr[title="Rang"]', 'abbreviated like in the league standings');

        $this->client->request('GET', sprintf(
            '/tournament/%s/category/%s',
            $this->fixture->tournament->id->toRfc4122(),
            $this->fixture->categories[1]->id->toRfc4122(),
        ));
        self::assertSelectorTextNotContains('main', 'Bälle');
        self::assertSelectorTextSame('main table thead th:first-child abbr[title="Rang"] [aria-hidden]', 'Rg.');
    }

    #[Test]
    public function theOverviewShowsTheFirstThreeOfAPlayedFinal(): void
    {
        $this->registerAll();
        $entries = $this->service(TournamentEntryRepository::class)->findWithPlayers(
            $this->fixture->tournament,
            $this->fixture->categories[1],
        );
        $final = new TournamentGroup($this->fixture->rounds[4], $this->fixture->categories[1], 'Final');

        foreach (array_slice($entries, offset: 0, length: 4) as $entry) {
            $final->add($entry);
        }

        $final->schedule(new \DateTimeImmutable('2027-08-31 19:30'), null, null);
        $final->publish(new \DateTimeImmutable('2027-09-01'));
        $entityManager = $this->service(EntityManagerInterface::class);
        $entityManager->persist($final);
        $entityManager->flush();
        $url = '/tournament/' . $this->fixture->tournament->id->toRfc4122();

        $this->client->request('GET', $url);
        self::assertSelectorNotExists('.podium', 'final not played yet');
        self::assertSelectorTextContains('.season-card', 'Klassierung ab 5');

        // The better placed player always wins: positions 1, 2, 3 are the first three.
        foreach (GameOrder::pairs(4) as $index => [$home, $away]) {
            $final->recordGame(
                $index + 1,
                $home,
                $away,
                $home < $away ? GameResult::fromSetCount(3, 1, 3) : GameResult::fromSetCount(1, 3, 3),
            );
        }

        $entityManager->flush();
        $crawler = $this->client->request('GET', $url);

        $names = static fn(TournamentEntry $entry): string => $entry->player->person->sortName;
        self::assertSame(
            array_map($names, array_slice($entries, offset: 0, length: 3)),
            $crawler->filter('.podium li a')->each(static fn(Crawler $link): string => $link->text()),
        );

        // The season overview names the winner of the final
        $this->client->request('GET', '/season/' . $this->fixture->tournament->season->slug);
        self::assertSelectorTextContains('.season-cards', 'Sieger: ' . $entries[0]->player->person->fullName);
    }

    #[Test]
    public function theHomePageListsTheGroupsWithTheirPlayersAndFirstPlace(): void
    {
        $this->registerAll();
        $entries = $this->service(TournamentEntryRepository::class)->findWithPlayers(
            $this->fixture->tournament,
            $this->fixture->categories[1],
        );
        $group = new TournamentGroup($this->fixture->rounds[1], $this->fixture->categories[1], 'Gruppe 1');

        foreach (array_slice($entries, offset: 0, length: 3) as $entry) {
            $group->add($entry);
        }

        $group->schedule(new \DateTimeImmutable('2027-09-03 19:30'), null, null);
        $group->publish(new \DateTimeImmutable('2027-09-01'));
        $entityManager = $this->service(EntityManagerInterface::class);
        $entityManager->persist($group);
        $entityManager->flush();
        $players = implode(', ', array_map(
            static fn(TournamentEntry $entry): string => $entry->player->person->lastName,
            array_slice($entries, offset: 0, length: 3),
        ));

        // In two days: previewed, the players in one cell.
        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', '/');
        self::assertNoMissingTranslations($this->client);
        $row = $crawler->filterXPath('//main//h2[.="7-Tage-Vorschau"]/following-sibling::div[1]//tbody/tr');
        self::assertSame(
            ['Fr. 03.09.2027 19:30', 'RLT 1. Runde, Kategorie 1 – Gruppe 1', $players, 'offen'],
            $row->filter('td')->each(static fn(Crawler $cell): string => $cell->text()),
        );
        self::assertSame('2', $row->filter('td')->eq(2)->attr('colspan'));

        // Played, nothing entered: awaiting its result.
        self::mockTime('2027-09-04 10:00');
        $crawler = $this->client->request('GET', '/');
        $row = $crawler->filterXPath('//main//h2[.="Resultat ausstehend"]/following-sibling::div[1]//tbody/tr');
        self::assertStringContainsString('Gruppe 1', $row->text());
        self::assertStringEndsWith('offen', $row->text());

        // One game entered: in the review, first place provisional.
        // (The requests rebooted the kernel: the group from the current entity manager.)
        $entityManager = $this->service(EntityManagerInterface::class);
        $stored = $entityManager->find(TournamentGroup::class, $group->id);
        \assert($stored instanceof TournamentGroup, description: 'group');
        $stored->recordGame(1, 1, 2, GameResult::fromSetCount(3, 1, 3));
        $entityManager->flush();
        $crawler = $this->client->request('GET', '/');
        self::assertCount(0, $crawler->filterXPath('//main//h2[.="Resultat ausstehend"]'));
        $row = $crawler->filterXPath('//main//h2[.="7-Tage-Rückschau"]/following-sibling::div[1]//tbody/tr');
        // The players ranked, the first place in bold; the result column only the state.
        self::assertSame(
            ['1. ' . $entries[0]->player->person->lastName],
            $row->filter('.match-list__players .match-winner')->each(
                static fn(Crawler $player): string => $player->text(),
            ),
        );
        self::assertSame('vorläufig', $row->filter('td.match-list__result')->text());
        self::assertSame(
            'Vorläufige Tabelle – die Punkte werden vergeben, sobald alle Spiele der Gruppe erfasst sind.',
            $row->filter('td.match-list__result a')->attr('title'),
        );

        // All games entered: played, the winner still in bold.
        $stored = $entityManager->find(TournamentGroup::class, $group->id);
        \assert($stored instanceof TournamentGroup, description: 'group');
        $stored->recordGame(2, 3, 1, GameResult::fromSetCount(0, 3, 3));
        $stored->recordGame(3, 2, 3, GameResult::fromSetCount(3, 0, 3));
        $entityManager->flush();
        $crawler = $this->client->request('GET', '/');
        $row = $crawler->filterXPath('//main//h2[.="7-Tage-Rückschau"]/following-sibling::div[1]//tbody/tr');
        self::assertSame('gespielt', $row->filter('td.match-list__result')->text());
        self::assertNull($row->filter('td.match-list__result a')->attr('title'));
        // Ranked by the group table: position 1 won both games, position 2 beat position 3.
        self::assertSame(
            [
                [
                    '1. ' . $stored->atPosition(1)->player->person->lastName,
                    $stored->atPosition(1)->player->person->fullName,
                ],
                [
                    '2. ' . $stored->atPosition(2)->player->person->lastName,
                    $stored->atPosition(2)->player->person->fullName,
                ],
                [
                    '3. ' . $stored->atPosition(3)->player->person->lastName,
                    $stored->atPosition(3)->player->person->fullName,
                ],
            ],
            $row->filter('.match-list__players > span')->each(static fn(Crawler $player): array => [
                $player->text(),
                (string) $player->attr('title'),
            ]),
        );
        self::assertSame('1. ' . $entries[0]->player->person->lastName, $row->filter('.match-winner')->text());

        // A week later: no longer listed.
        self::mockTime('2027-09-11 10:00');
        $this->client->request('GET', '/');
        self::assertSelectorTextNotContains('main', 'Gruppe 1');
    }

    #[Test]
    public function theSeasonScheduleListsAndFiltersTheGroups(): void
    {
        // A cup match on 7 September with teams of other clubs.
        $match = new MatchFixture(cup: true, season: $this->fixture->season)->match;
        $this->registerAll();
        $entityManager = $this->service(EntityManagerInterface::class);
        $groups = [];

        // Category 1: Alpha 1, Alpha 2, Beta 1 … (from 5); category 2: Beta 3 only (3–4).
        foreach ([1 => '2027-09-03 19:30', 2 => '2027-09-10 23:30'] as $number => $date) {
            $category = $this->fixture->categories[$number];
            $group = new TournamentGroup($this->fixture->rounds[1], $category, 'Gruppe ' . $number);

            foreach ($this->service(TournamentEntryRepository::class)->findWithPlayers(
                $this->fixture->tournament,
                $category,
            ) as $entry) {
                $group->add($entry);
            }

            $group->schedule(new \DateTimeImmutable($date), null, null);
            $group->publish(new \DateTimeImmutable('2027-09-01'));
            $entityManager->persist($group);
            $groups[$number] = $group;
        }

        $draft = new TournamentGroup($this->fixture->rounds[1], $this->fixture->categories[1], 'Entwurf');
        $draft->schedule(new \DateTimeImmutable('2027-09-04 19:30'), null, null);
        $entityManager->persist($draft);
        $groups[1]->recordGame(1, 1, 2, GameResult::fromSetCount(3, 1, 3));
        $entityManager->flush();
        $winner = $groups[1]->atPosition(1)->player->person->lastName;
        $first = 'RLT 1. Runde, Kategorie 1 – Gruppe 1';
        $second = 'RLT 1. Runde, Kategorie 2 – Gruppe 2';

        // By date among the matches, drafts not.
        $this->client->enableProfiler();
        $all = $this->scheduledGroups([]);
        self::assertNoMissingTranslations($this->client);
        self::assertCount(3, $all);
        self::assertSame([$first, $second], [$all[0], $all[2]]);
        self::assertSelectorTextSame('table.match-list tbody tr:first-child .match-winner', '1. ' . $winner);
        self::assertSelectorTextSame('table.match-list tbody tr:first-child td:last-child', 'vorläufig');

        $category = $this->fixture->categories[1]->id->toRfc4122();
        self::assertSame([$first], $this->scheduledGroups(['category' => $category]));
        // The end date is included.
        self::assertSame([$second], $this->scheduledGroups(['from' => '2027-09-10', 'to' => '2027-09-10']));
        self::assertSame([$first], $this->scheduledGroups(['to' => '2027-09-03']));

        // Clubs without a team can be chosen; the group keeps the other clubs' players.
        self::assertSame([$first], $this->scheduledGroups(['club' => 'alpha']));
        self::assertSelectorTextContains('table.match-list tbody', 'Beta');
        self::assertSame([$first, $second], $this->scheduledGroups(['club' => 'beta']));

        // Teams don't play in tournaments: only the cup match.
        self::assertSame([$all[1]], $this->scheduledGroups(['team' => $match->homeTeam?->id->toRfc4122()]));
    }

    /**
     * @param array<string, ?string> $filter
     *
     * @return list<string> the group column of the season schedule
     */
    private function scheduledGroups(array $filter): array
    {
        $crawler = $this->client->request(
            'GET',
            '/season/' . $this->fixture->season->slug . '/schedule',
            array_filter($filter),
        );
        self::assertResponseIsSuccessful();

        return array_values($crawler
            ->filter('table.match-list tbody tr td:nth-child(2)')
            ->each(static fn(Crawler $cell): string => $cell->text()));
    }

    #[Test]
    public function tkWithdrawsOnlyPlayersWhoAreInNoPublishedGroup(): void
    {
        $this->registerAll();
        $draw = $this->service(TournamentDraw::class);
        $registration = $this->service(TournamentRegistration::class);
        $tk = AppUserFactory::new()->tk()->create();
        $draw->propose($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();
        $group = $this->roundGroups()[0];
        $count = $group->entries->count();
        $second = $group->atPosition(2);
        $third = $group->atPosition(3);

        // Draft: the player leaves the group, the others move up
        $registration->withdraw($second, $tk);
        $this->service(EntityManagerInterface::class)->flush();
        $group = refresh($group);
        self::assertCount($count - 1, $group->entries);
        self::assertSame($third, $group->atPosition(2));
        self::assertSame(
            range(1, $count - 1),
            array_values(array_map(static fn($membership): int => $membership->position, $group->entries->toArray())),
        );

        // Published: the results stay, the player cannot be withdrawn
        $this->publish($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->service(EntityManagerInterface::class)->flush();

        try {
            $registration->withdraw($third, $tk);
            self::fail('A player of a published group cannot be withdrawn.');
        } catch (TournamentImpossible $exception) {
            self::assertSame('played', $exception->reason);
        }

        // The entries page offers "Abmelden" only for players in no published group
        $this->client->loginUser($tk);
        $entriesUrl = '/admin/competition/' . $this->fixture->tournament->id->toRfc4122() . '/entries';
        $this->client->request('GET', $entriesUrl);
        $this->client->enableProfiler();
        $this->client->request('GET', $entriesUrl);
        self::assertResponseIsSuccessful();
        self::assertLessThan(15, $this->queryCount(), 'classifications, clubs and players are loaded in batches');
        $withdraw = 'form[action$="/withdraw"] input[name="entry"][value="%s"]';
        self::assertSelectorNotExists(sprintf($withdraw, $third->id->toRfc4122()));
        $other = array_find(
            $this->service(EntityManagerInterface::class)->getRepository(TournamentEntry::class)->findAll(),
            fn(TournamentEntry $entry): bool => true === $entry
                ->category
                ?->id
                ->equals($this->fixture->categories[2]->id),
        );
        self::assertInstanceOf(TournamentEntry::class, $other, 'category 2 is not drawn yet');
        self::assertSelectorExists(sprintf($withdraw, $other->id->toRfc4122()));
    }

    #[Test]
    public function playerPageListsTournamentGamesWithoutAnnulledOnesInTheRecord(): void
    {
        $this->registerAll();
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($this->fixture->rounds[1], $this->fixture->categories[1]);
        $this->publish($this->fixture->rounds[1], $this->fixture->categories[1]);
        $group = $this->roundGroups()[0];
        $group->recordGame(1, 1, 2, GameResult::fromSetCount(3, 1, 3));
        $group->recordGame(2, 3, 1, GameResult::fromSetCount(3, 0, 3));
        $group->changeStatus($group->atPosition(3), EntryStatus::Excused);
        $this->service(EntityManagerInterface::class)->flush();
        $player = $group->atPosition(1)->player;

        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', '/player/' . $player->id->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);

        // The season's singles over all competitions: the annulled game is left out.
        $card = $crawler
            ->filter('.record-card')
            ->reduce(static fn(Crawler $node): bool => 'Einzel' === $node->filter('h2')->text());
        self::assertCount(1, $card);
        self::assertStringContainsString('1:0', $card->filter('.record-card__score')->text(), 'annulled game left out');

        $section = $crawler->filter('.game-section');
        self::assertCount(1, $section);
        self::assertStringContainsString($this->fixture->rounds[1]->name, $section->filter('h3')->text());
        self::assertCount(1, $section->filter(sprintf('h3 a[href="/tournament-group/%s"]', $group->id->toRfc4122())));
        self::assertCount(2, $section->filter('tr.player-game'));
        self::assertCount(1, $section->filter('tr.player-game--won:not(.annulled)'));
        self::assertCount(1, $section->filter('tr.player-game--lost.annulled'));
        self::assertSame('1:0', $section->filter('.player-games__record')->text());
        // The match column holds the evening's Elo change (one rated single won) under the header "Elo"
        self::assertSame('Elo', $section->filter('thead th')->last()->text());
        self::assertCount(4, $section->filter('tbody tr')->first()->filter('td'), 'no extra column');
        self::assertMatchesRegularExpression('/^\+\d+$/', $section->filter('.player-game__match .elo-change')->text());
    }

    private function queryCount(): int
    {
        $profile = $this->client->getProfile();
        self::assertInstanceOf(\Symfony\Component\HttpKernel\Profiler\Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(\Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector::class, $collector);

        return $collector->getQueryCount();
    }

    private function registerAll(): void
    {
        $registration = $this->service(TournamentRegistration::class);

        foreach ($this->fixture->clubs as $name => $club) {
            $registration->register(
                $this->fixture->tournament,
                $club,
                $registration->candidates($this->fixture->tournament, $club),
                $this->fixture->admins[$name],
            );
        }

        $this->service(EntityManagerInterface::class)->flush();
    }

    /**
     * @return list<TournamentGroup>
     */
    private function roundGroups(): array
    {
        return $this->service(TournamentGroupRepository::class)->findByRoundAndCategory(
            $this->fixture->rounds[1],
            $this->fixture->categories[1],
        );
    }

    private function gamesOfFirstGroup(): int
    {
        $this->service(EntityManagerInterface::class)->clear();

        return $this->roundGroups()[0]->games->count();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    /**
     * Dates the groups (needed before publishing) and publishes them.
     */
    private function publish(TournamentRound $round, Category $category): void
    {
        $draw = $this->service(TournamentDraw::class);

        foreach ($this->service(TournamentGroupRepository::class)->findByRoundAndCategory(
            $round,
            $category,
        ) as $group) {
            $draw->schedule($group, $round->weekFrom->setTime(19, 30), null, null);
        }

        $draw->publish($round, $category);
    }
}
