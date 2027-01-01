<?php

declare(strict_types=1);

namespace App\Tests\Functional\Match;

use App\Domain\Match\MatchStatus;
use App\Domain\Match\Side;
use App\Entity\MatchScheduleChange;
use App\Entity\Player;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Factory\ClubFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\LeagueTeamTrait;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;
use function Zenstruck\Foundry\Persistence\save;

#[ResetDatabase]
final class MatchPageTest extends WebTestCase
{
    use LeagueTeamTrait;
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;
    private MatchFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-09-07 23:00');
        $this->client = static::createClient();
        $this->fixture = new MatchFixture();
    }

    #[Test]
    public function anonymousVisitorsSeeTheOpenMatchButCannotEnterAResult(): void
    {
        $this->client->enableProfiler();
        $this->client->request('GET', $this->url());

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextSame('h1', 'Heim 1 –:– gegen Gast 1');
        self::assertSelectorNotExists('.match-meta .badge', 'an open match has no status');
        self::assertSelectorExists(sprintf('h1 a[href="/team/%s"]', self::leagueTeamId('Heim', 1)));
        self::assertSelectorExists(sprintf('h1 a[href="/team/%s"]', self::leagueTeamId('Gast', 1)));
        self::assertSelectorTextSame(
            'nav.breadcrumb',
            'Saison 2027/28 › Mannschaftsmeisterschaft › Kategorie A – Gruppe A1',
        );
        self::assertSelectorExists('nav.breadcrumb a[href="/season/zh-2027-28"]');
        self::assertSelectorExists(sprintf(
            'nav.breadcrumb a[href="/group/%s"]',
            $this->fixture->match->group?->id->toRfc4122(),
        ));
        self::assertSelectorTextContains('body', 'Dienstag, 07.09.2027, 20:00 Uhr');
        self::assertSelectorTextContains('body', 'Noch kein Resultat erfasst.');
        $mapLink = $this->client->getCrawler()->selectLink('Auf Google Maps anzeigen')->attr('href');
        self::assertStringStartsWith(
            'https://www.google.com/maps/search/?api=1&query=Halle%20Heim%2C%20',
            (string) $mapLink,
        );
        self::assertStringEndsWith('Z%C3%BCrich', (string) $mapLink);
        self::assertSelectorTextContains('.match-meta', 'Halle Heim, ');
        self::assertSelectorExists('.match-meta a[href*="#venue-"]', 'the name links to the venue');
        self::assertSelectorNotExists('a:contains("Resultat erfassen")');
        self::assertSelectorTextContains('main', 'Melde dich an, um das Resultat zu erfassen.');

        $this->client->clickLink('Melde dich an');
        self::assertResponseRedirects('/login');
    }

    #[Test]
    public function aMatchWithoutResultOfAPastSeasonIsOnlyCorrectedByTheTk(): void
    {
        // The season (2027/28) is over: e.g. an old season imported without all results.
        self::mockTime('2028-07-01 12:00');
        $this->client->request('GET', $this->url());
        self::assertSelectorTextContains('main', 'Noch kein Resultat erfasst.');
        self::assertSelectorTextContains('.match-meta', 'Halle Heim, ');
        self::assertSelectorNotExists('a.map-link', 'no way to the venue for a past date');
        self::assertSelectorTextNotContains('main', 'Melde dich an');

        $this->client->loginUser($this->fixture->reporter());

        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists('a:contains("Resultat erfassen")');
        $this->client->request('GET', $this->url() . '/edit');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->url() . '/edit');
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function onlyTheTwoClubsAndTheTkEnterTheReport(): void
    {
        $match = $this->fixture->match;
        $season = $match->competition->season;
        $homeTeam = $match->homeTeam;
        $awayTeam = $match->awayTeam;
        self::assertNotNull($homeTeam);
        self::assertNotNull($awayTeam);
        $substitute = PlayerRegistrationFactory::createOne(['club' => $awayTeam->club, 'season' => $season]);
        $captain = PersonFactory::createOne();
        $homeTeam->changeContact($captain, $homeTeam->venue);
        save($homeTeam);

        foreach ([
            'regular player' => AppUserFactory::createOne(['person' => $this->fixture->away[0]->person]),
            'substitute' => AppUserFactory::createOne(['person' => $substitute->player->person]),
            'captain' => AppUserFactory::createOne(['person' => $captain]),
            'club admin' => AppUserFactory::new()->adminOf($awayTeam->club)->create(),
            'TK' => AppUserFactory::new()->tk()->create(),
        ] as $who => $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', $this->url());
            self::assertSelectorExists('a:contains("Resultat erfassen")', $who);
            $this->client->request('GET', $this->url() . '/edit');
            self::assertSelectorExists('form[name="match_report"]', $who);
        }

        $formerPlayer = PlayerRegistrationFactory::createOne([
            'club' => $homeTeam->club,
            'season' => SeasonFactory::new()->forYear(2026)->create(),
        ]);

        foreach ([
            'no player' => AppUserFactory::createOne(),
            'other club' => AppUserFactory::createOne([
                'person' => PlayerRegistrationFactory::createOne(['season' => $season])->player->person,
            ]),
            'other season' => AppUserFactory::createOne(['person' => $formerPlayer->player->person]),
            'admin of another club' => AppUserFactory::new()->adminOf(ClubFactory::createOne())->create(),
        ] as $who => $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', $this->url());
            self::assertSelectorNotExists('a:contains("Resultat erfassen")', $who);
            $this->client->request('GET', $this->url() . '/edit');
            self::assertResponseRedirects($this->url(), message: $who);
            $this->client->request('POST', $this->url() . '/edit');
            self::assertResponseStatusCodeSame(403, $who);
            $this->client->request('POST', $this->url() . '/scoresheet');
            self::assertResponseStatusCodeSame(403, $who);
        }
    }

    #[Test]
    public function loggedInUserEntersReport(): void
    {
        $this->client->loginUser($this->fixture->reporter(['person' => PersonFactory::new([
            'firstName' => 'Erika',
            'lastName' => 'Erfasser',
        ])]));

        $this->client->request('GET', $this->url());
        self::assertSelectorTextNotContains('main', 'Melde dich an');
        $this->client->clickLink('Resultat erfassen');
        $this->client->enableProfiler();
        $this->client->submitForm('Spielbericht speichern', $this->report([
            1 => ['sets' => ['5', '-9', '10', '7']],
            3 => ['outcome' => 'walkover_home'],
            5 => ['setScore' => '1:3'],
        ], ['Z' => 'unknown']));

        self::assertResponseRedirects($this->url());
        $match = refresh($this->fixture->match);
        self::assertSame(MatchStatus::Played, $match->status);
        self::assertSame([9, 1], [$match->homeGames, $match->awayGames]);
        self::assertNotNull($match->enteredAt);
        self::assertNull($match->adminChangedAt);

        $this->client->enableProfiler();
        $this->client->followRedirect();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextSame('h1', 'Heim 1 9: zu 1 Gast 1');
        self::assertSelectorTextSame('h1 .scoreboard__team--winner', 'Heim 1');
        self::assertSelectorTextContains('main', 'Erfasst von Erika Erfasser am 07.09.2027 23:00');
        self::assertSelectorTextNotContains('main', 'Geändert', 'Not changed by the TK');
        self::assertSelectorTextContains('.alert--success', 'Du kannst ihn bis 23:30 Uhr noch ändern.');
        self::assertSelectorTextSame('.actions a.button', 'Bearbeiten (bis 23:30)');
        self::assertSelectorTextContains('table.games', '11:5');
        self::assertSelectorExists('.map-link', 'the map link up to the day of the match, also with a result');
        self::assertSelectorTextContains('table.games', '12:10');
        self::assertSelectorTextContains('table.games', 'Unbekannter Spieler (wo)');
        self::assertSelectorTextContains('table.lineup', 'Spieler, Heim1');
        // The lineup is folded away; the games show each player's classification on the match day.
        self::assertSelectorExists('details.lineups-details:not([open]) table.lineup');
        self::assertSelectorTextSame('table.games tbody tr:nth-child(1) td:nth-of-type(1) .badge--classification', '5');
        self::assertSelectorTextContains('body', 'Bälle: 307:96');
        self::assertSelectorTextContains('table.games thead', '1. Satz');
        // The winner of each game in bold: game 1 (3:1) the home player, game 5 (1:3) the away player.
        self::assertSelectorExists('table.games tbody tr:nth-child(1) td:nth-of-type(1).game-winner');
        self::assertSelectorNotExists('table.games tbody tr:nth-child(1) td:nth-of-type(2).game-winner');
        self::assertSelectorExists('table.games tbody tr:nth-child(5) td:nth-of-type(2).game-winner');

        // The group standings show the balls too (set scores entered).
        self::assertNotNull($match->group);
        $this->client->request('GET', '/group/' . $match->group->id->toRfc4122());
        self::assertSelectorTextContains('table.standings tbody [popover]', 'Bälle 307:96 (+211)');
        self::assertSelectorNotExists('a[href$="/edit"]', 'A result can only be changed by the TK.');
    }

    #[Test]
    public function theUserWhoEnteredTheReportChangesItWithin30Minutes(): void
    {
        $user = $this->fixture->reporter();
        $this->client->loginUser($user);
        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('Spielbericht speichern', $this->report([]));

        // Another user can't change it.
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists('.actions a.button');
        $this->client->request('GET', $this->url('/edit'));
        self::assertResponseStatusCodeSame(403);

        // The user who entered it does – the window doesn't restart with the change.
        self::mockTime('2027-09-07 23:20');
        $this->client->loginUser($user);
        $this->client->request('GET', $this->url());
        $this->client->clickLink('Bearbeiten (bis 23:30)');
        self::assertSelectorTextContains(
            '.alert',
            'Du kannst den Spielbericht bis 23:30 Uhr ändern, danach nur noch die TK.',
        );
        $this->client->submitForm('Spielbericht speichern', $this->report([1 => ['sets' => ['-5', '-5', '-5']]]));
        self::assertResponseRedirects($this->url());
        $match = refresh($this->fixture->match);
        self::assertSame([9, 1], [$match->homeGames, $match->awayGames]);
        self::assertSame('2027-09-07 23:00', $match->enteredAt?->format('Y-m-d H:i'));
        self::assertNull($match->adminChangedAt, 'Not a TK correction');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Du kannst ihn bis 23:30 Uhr noch ändern.');

        // A form opened in time but saved too late is rejected (strict 30 minutes).
        $this->client->request('GET', $this->url('/edit'));
        $form = $this->client->getCrawler()->selectButton('Spielbericht speichern')->form();
        self::mockTime('2027-09-07 23:30');
        $this->client->submit($form, $this->report([]));
        self::assertResponseRedirects($this->url());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Die Frist für Änderungen ist abgelaufen.');
        self::assertSame([9, 1], [
            refresh($this->fixture->match)->homeGames,
            refresh($this->fixture->match)->awayGames,
        ]);
        self::assertSelectorNotExists('.actions a.button');
        $this->client->request('GET', $this->url('/edit'));
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function aTeamThatDidNotTurnUpLosesByForfeit(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $crawler = $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorExists('select[name="match_report[noShow]"] option[value=""]');
        self::assertSelectorNotExists('select[name="match_report[noShow]"] option[selected]', 'Played by default');
        self::assertSelectorExists('details.no-show-details:not([open])', 'Folded away: rarely needed');
        self::assertCount(0, $crawler->filter('[data-match-outcome-target="played"][hidden]'));

        // No lineup and games needed.
        $this->client->submitForm('Spielbericht speichern', [
            'match_report[noShow]' => 'away',
            'match_report[remarks]' => 'Gast nicht erschienen.',
        ]);

        self::assertResponseRedirects($this->url());
        $match = refresh($this->fixture->match);
        self::assertSame(MatchStatus::Forfeit, $match->status);
        self::assertSame([10, 0], [$match->homeGames, $match->awayGames]);
        self::assertCount(0, $match->games);
        self::assertNotNull($match->enteredAt);
        self::assertNull($match->adminChangedAt);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Forfait der Gastmannschaft');
        self::assertSelectorTextContains('main', 'Gast nicht erschienen.');
        self::assertSelectorTextContains('.alert--success', 'Du kannst ihn bis 23:30 Uhr noch ändern.');

        // Within the 30 minutes: the no-show is preselected, lineup and games hidden; back to a played match.
        $crawler = $this->client->clickLink('Bearbeiten (bis 23:30)');
        self::assertSelectorExists('select[name="match_report[noShow]"] option[value="away"][selected]');
        self::assertSelectorExists('details.no-show-details[open]');
        self::assertCount(1, $crawler->filter('[data-match-outcome-target="played"][hidden]'));
        $this->client->submitForm('Spielbericht speichern', [
            'match_report[noShow]' => '',
            ...$this->report([]),
        ]);
        self::assertResponseRedirects($this->url());
        $match = refresh($this->fixture->match);
        self::assertSame(MatchStatus::Played, $match->status);
        self::assertSame([10, 0], [$match->homeGames, $match->awayGames]);
        self::assertCount(10, $match->games);
    }

    #[Test]
    public function aPlayedMatchStillNeedsTheLineup(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('Spielbericht speichern', ['match_report[noShow]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(MatchStatus::Scheduled, refresh($this->fixture->match)->status);
    }

    #[Test]
    public function theFormKeepsADraftOnTheDeviceAndWorksOffline(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/edit'));
        self::assertNoMissingTranslations($this->client);

        // form_draft_controller.js (localStorage per match) and offline_controller.js (service worker, banner)
        $form = $this->client->getCrawler()->filter('form[name="match_report"]');
        self::assertStringContainsString('form-draft offline', (string) $form->attr('data-controller'));
        self::assertSame(
            'match_report:' . $this->fixture->match->id->toRfc4122(),
            $form->attr('data-form-draft-key-value'),
        );
        self::assertSame('false', $form->attr('data-form-draft-prefilled-value'));
        self::assertSame('Entwurf gespeichert um %time%.', $form->attr('data-form-draft-status-text-value'));
        // Shown by the script only when the browser can keep the draft.
        self::assertSelectorExists('form[name="match_report"] [data-form-draft-target="notice"][hidden]');
        self::assertSelectorTextContains(
            '[data-form-draft-target="notice"]',
            'Gezählt und für alle sichtbar sind sie erst mit «Spielbericht speichern».',
        );
        self::assertSelectorExists('[data-offline-target="banner"][hidden]');
        // Stateless CSRF token: a form opened hours before (or offline) can still be saved.
        self::assertSelectorExists(
            'input[name="match_report[_token]"][value="csrf-token"][data-controller="csrf-protection"]',
        );
        self::assertSelectorExists('body[data-signed-in="true"]');
        self::assertSame('false', $form->attr('data-form-draft-submitted-value'));

        // Shown again after a rejected save: the server's values become the draft (no restore over them).
        $crawler = $this->client->submitForm('Spielbericht speichern', ['match_report[noShow]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            'true',
            $crawler->filter('form[name="match_report"]')->attr('data-form-draft-submitted-value'),
        );
    }

    #[Test]
    public function aCoveredLineupStaysCoveredAfterARejectedSave(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('Spielbericht speichern', ['covered_singles_home' => '1']);

        self::assertResponseStatusCodeSame(422);
        self::assertInputValueSame('covered_singles_home', '1');
        self::assertInputValueSame('covered_singles_away', '');
    }

    #[Test]
    public function theFormHasTheLiveResultInTheTitleAndBesideTheSaveButton(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $crawler = $this->client->request('GET', $this->url('/edit'));

        // Filled in and shown by match_score_controller.js.
        $form = $crawler->filter('form[name="match_report"]');
        $score = $crawler->filter('[data-controller="match-score"]');
        self::assertSame('3', $score->attr('data-match-score-sets-to-win-value'));
        self::assertSame('Sätze %sets%', $score->attr('data-match-score-sets-text-value'));
        self::assertCount(1, $score->filter('form[name="match_report"]'), 'title and form in the same controller');
        self::assertCount(10, $form->filter('tr[data-match-score-target="game"]'));
        self::assertSame('A-X', $form->filter('tr[data-match-score-target="game"]')->attr('data-label'));
        self::assertCount(
            1,
            $form->filter('select[name="match_report[noShow]"][data-match-score-target="noShow"][data-action]'),
        );
        self::assertSelectorExists('.live-result[hidden] + button[type="submit"]');
        // Number keypad on phones; its point or comma becomes the colon (set_score_controller.js).
        self::assertCount(
            60,
            $form->filter('input.set-input[inputmode="decimal"][data-action^="input->set-score#separate"]'),
        );
        self::assertCount(2, $score->filter('h1 [data-match-score-target="score"] > .scoreboard__number'));
        self::assertSelectorTextSame('[data-match-score-target="home"]', 'Heim 1');
        // Opens the phone's keyboard in the player lists (touch_select.js)
        self::assertSelectorExists('body[data-select-search="In der Liste suchen"]');
        self::assertStringStartsWith('Heim 1 – Gast 1 – ', $crawler->filter('head > title')->text());
        // The keyboard of phones does not push the title out of view.
        self::assertSame(
            'width=device-width, initial-scale=1, interactive-widget=resizes-content',
            $crawler->filter('meta[name="viewport"]')->attr('content'),
        );

        // Singles and doubles of both sides can be covered (lineup_cover_controller.js); without JavaScript they never are.
        self::assertSame(
            ['singles-home', 'doubles-home', 'singles-away', 'doubles-away'],
            $form->filter('[data-lineup-cover-target="part"]')->extract(['id']),
        );
        self::assertCount(3, $form->filter('#singles-home [data-cover="fields"] select'));
        self::assertCount(2, $form->filter('#doubles-away [data-cover="fields"] select'));
        self::assertCount(4, $form->filter('fieldset > button[data-lineup-cover-target="cover"][hidden]'));
        self::assertCount(4, $form->filter('[data-cover="covered"][hidden]'));
        self::assertCount(1, $form->filter('a[data-lineup-cover-target="choose"][hidden]'));

        // First names below the games (game_players_controller.js): the fields and the names to read
        $names = $form->filter('[data-game-players-target="names"]');
        self::assertSame(['[lineup][A]', '[lineup][X]'], [$names->attr('data-home'), $names->attr('data-away')]);
        self::assertSame('[doubles][home1] [doubles][home2]', $names->eq(6)->attr('data-home'));
        $player = $this->fixture->home[0];
        self::assertSame(
            $player->person->firstName,
            $form->filter(sprintf('select[name$="[lineup][A]"] option[value="%s"]', $player->id))->attr(
                'data-first-name',
            ),
        );
        self::assertSame(
            'Niemand',
            $form->filter('select[name$="[lineup][A]"] option[value="none"]')->attr('data-first-name'),
        );
        self::assertSelectorTextSame('[data-match-score-target="away"]', 'Gast 1');
    }

    #[Test]
    public function theFormHasAScorePadForTouchDevices(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $crawler = $this->client->request('GET', $this->url('/edit'));

        // Opened and filled in by score_pad_controller.js; without JavaScript the fields are typed as usual.
        $pad = $crawler->filter('form[name="match_report"] [data-controller~="score-pad"]');
        self::assertSame('Heim 1', $pad->attr('data-score-pad-home-name-value'));
        self::assertSame('Gast 1', $pad->attr('data-score-pad-away-name-value'));
        self::assertSame('%number%. Satz', $pad->attr('data-score-pad-set-text-value'));
        self::assertSame('Satz für %name%', $pad->attr('data-score-pad-side-text-value'));
        self::assertSame('ab %score%', $pad->attr('data-score-pad-more-text-value'));
        self::assertCount(10, $pad->filter('tr[data-score-pad-target="game"][data-label] .games__tally'));
        self::assertSame('3', $pad->attr('data-game-state-sets-to-win-value'));
        self::assertCount(10, $pad->filter('tr[data-game-state-target="game"]'));
        self::assertCount(0, $pad->filter('input[readonly]'));

        // A button for each result of a set: 0 to 9 points of the loser per side, none of them submits the form.
        $popover = $pad->filter('[popover][data-score-pad-target="pad"]');
        foreach (['home', 'away'] as $side) {
            self::assertSame(
                array_map(strval(...), range(0, 9)),
                $popover
                    ->filter(sprintf('[data-score-pad-target="result"][data-side="%s"]', $side))
                    ->extract([
                        'data-points',
                    ]),
            );
        }
        self::assertCount(0, $popover->filter('button:not([type="button"])'));
        self::assertCount(1, $pad->filter('.set-alternatives [data-score-pad-target="padSwitch"][hidden]'));
        self::assertCount(1, $pad->filter('.set-alternatives [data-score-pad-target="keyboardSwitch"][hidden]'));
        self::assertCount(1, $pad->filter('[data-score-pad-target="done"][hidden]'));
    }

    #[Test]
    public function aChangeByTheTkEndsTheWindow(): void
    {
        $user = $this->fixture->reporter();
        $this->client->loginUser($user);
        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('Spielbericht speichern', $this->report([]));

        self::mockTime('2027-09-07 23:05');
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->url('/manage'));
        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[publicNote]' => 'Geprüft']);

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url('/edit'));
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function withSetCountsOnlyTheSetColumnsAreLeftOut(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/edit'));
        self::assertNoMissingTranslations($this->client);
        // Nothing entered: the points per set, "Nur Sätze" only after switching (set_columns_controller.js).
        self::assertSelectorExists('[data-controller~="set-columns"][data-set-columns-mode-value="points"]');
        self::assertSelectorTextSame('details.set-alternatives:not([open]) > summary', 'Alternative Eingaben');
        self::assertSelectorTextContains('.set-alternatives button.set-help--points', 'Satzpunkte nicht bekannt?');
        self::assertSelectorExists('th.games__score');
        self::assertSelectorExists('td.games__set input[name="match_report[games][1][set1]"]');
        $this->client->submitForm(
            'Spielbericht speichern',
            $this->report(array_replace(
                array_fill(1, 10, ['sets' => [], 'setScore' => '3:1']),
                [3 => ['sets' => [], 'outcome' => 'walkover_home']],
            )),
        );
        self::assertResponseRedirects($this->url());

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextNotContains('table.games thead', '1. Satz');
        self::assertCount(5, $crawler->filter('table.games thead th'), 'game, teams, sets, games');
        self::assertCount(4, $crawler->filter('table.games tbody tr')->first()->filter('td'));
        self::assertSelectorTextContains('table.games tfoot', '30:9');
        self::assertSelectorTextNotContains('main', 'Bälle', 'Not even the 33 balls of the walkover');

        // Changing it: only the set results are entered, so the form starts with "Nur Sätze".
        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorExists('[data-set-columns-mode-value="score"]');
        self::assertSelectorTextContains('.set-alternatives button.set-help--score', 'Satzpunkte eintragen');
    }

    #[Test]
    public function aReportWithPointsAndSetResultsShowsBothColumns(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('Spielbericht speichern', $this->report([5 => ['setScore' => '1:3']]));

        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorExists('[data-set-columns-mode-value="both"]', 'Nothing entered is hidden');
    }

    #[Test]
    public function showsValidationErrorsPerGame(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('Spielbericht speichern', $this->report([
            1 => ['sets' => ['11:10', '5', '5']],
            2 => ['sets' => ['5', '-5']],
            4 => ['sets' => ['5', '5', '5'], 'setScore' => '3:0'],
        ], ['B' => $this->fixture->home[0]->id->toRfc4122()]));

        self::assertResponseStatusCodeSame(422);
        $page = (string) $this->client->getResponse()->getContent();
        self::assertSelectorCount(3, 'tr.row-error');
        self::assertStringContainsString('Ungültiger Satz 11:10', $page);
        self::assertStringContainsString('Das Spiel ist nicht beendet', $page);
        self::assertStringContainsString('Entweder die Sätze oder nur das Satzresultat eingeben.', $page);
        // The home team has the same player at A and B: once in its fieldset, both fields are marked.
        self::assertSelectorCount(1, '.lineup-errors li');
        self::assertSelectorTextSame(
            '.lineups fieldset:first-child .lineup-errors',
            'Ein Spieler kann nur einmal aufgestellt werden.',
        );
        self::assertSame(
            ['match_report[lineup][A]', 'match_report[lineup][B]'],
            $this->client->getCrawler()->filter('.lineups select[aria-invalid="true"]')->extract(['name']),
        );
        self::assertFalse(refresh($this->fixture->match)->hasResult());
    }

    #[Test]
    public function missingPlayersAreOneErrorPerTeam(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url('/edit'));
        $this->client->enableProfiler();
        $this->client->submitForm('Spielbericht speichern', $this->report([], ['X' => '', 'Z' => '']));

        self::assertResponseStatusCodeSame(422);
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorNotExists('.lineups fieldset:first-child .lineup-errors');
        self::assertSelectorTextSame(
            '.lineups fieldset:last-child .lineup-errors',
            'Bitte alle Spieler wählen (oder «Nicht angetreten»).',
        );
        self::assertSelectorCount(1, '.lineups ul li');
        self::assertSelectorCount(2, '.is-invalid select[aria-describedby="lineup-errors-away"]');

        // Nothing selected at all: one error per team, for the doubles too
        $this->client->submitForm('Spielbericht speichern', [
            ...$this->report([], array_fill_keys(['A', 'B', 'C', 'X', 'Y', 'Z'], value: '')),
            'match_report[doubles][home1]' => '',
            'match_report[doubles][home2]' => '',
            'match_report[doubles][away1]' => '',
            'match_report[doubles][away2]' => '',
        ]);
        self::assertSelectorCount(2, '.lineup-errors li');
        self::assertSelectorCount(10, '.is-invalid select[aria-invalid="true"]');
    }

    #[Test]
    public function teamWithTwoPlayersLosesTheMissingPlayersGamesByWalkover(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url('/edit'));
        $walkover = ['outcome' => 'walkover_home'];

        // Z did not appear, but game 5 (A-Z) is entered as played; the home doubles lacks a player but
        // is entered as won by home.
        $this->client->submitForm('Spielbericht speichern', [
            ...$this->report([3 => $walkover, 8 => $walkover], ['Z' => 'none']),
            'match_report[doubles][home2]' => 'none',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorCount(2, 'tr.row-error');
        $page = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Spiel als «w.o. für Heim» oder «nicht gespielt» erfassen.', $page);
        self::assertStringContainsString('Spiel als «w.o. für Gast» oder «nicht gespielt» erfassen.', $page);
        self::assertInputValueSame('match_report[games][5][set1]', '3');

        $this->client->submitForm('Spielbericht speichern', [
            ...$this->report([3 => $walkover, 5 => $walkover, 7 => $walkover, 8 => $walkover], ['Z' => 'none']),
            'match_report[doubles][away2]' => 'none',
        ]);
        self::assertResponseRedirects($this->url());

        $match = refresh($this->fixture->match);
        self::assertTrue($match->isPositionEmpty(Side::Away, 'Z'));
        self::assertCount(5, $match->lineup);
        self::assertSame([10, 0], [$match->homeGames, $match->awayGames]);
        self::assertCount(1, $match->games->get(6)?->playersOf(Side::Away) ?? [], 'Doubles with one away player');

        $this->client->enableProfiler();
        $crawler = $this->client->followRedirect();
        self::assertNoMissingTranslations($this->client);
        self::assertStringNotContainsString('Unbekannter Spieler', $crawler->filter('main')->text());
        self::assertStringContainsString('Z Nicht angetreten', $crawler->filter('table.lineup')->eq(1)->text());
        self::assertSame(
            'Nicht angetreten (wo)',
            trim($crawler->filter('table.games tbody tr')->eq(2)->filter('td')->eq(1)->text()),
        );

        // The TK sees the stored choice again, and the match is not listed under "Unbekannte Spieler".
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorExists('select[name="match_report[lineup][Z]"] option[value="none"][selected]');
        self::assertSelectorExists('select[name="match_report[doubles][away2]"] option[value="none"][selected]');
        $crawler = $this->client->request('GET', '/admin/team-match?filters[unknownPlayers]=1');
        self::assertCount(0, $crawler->filter('tbody tr[data-id]'));
    }

    #[Test]
    public function tkCorrectsBetweenMissingAndPresentPlayer(): void
    {
        $this->enterAsUser();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $walkover = ['outcome' => 'walkover_home'];

        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('Spielbericht speichern', $this->report([
            3 => $walkover,
            5 => $walkover,
            8 => $walkover,
        ], [
            'Z' => 'none',
        ]));
        self::assertResponseRedirects();
        $match = refresh($this->fixture->match);
        self::assertTrue($match->isPositionEmpty(Side::Away, 'Z'));
        self::assertSame([], $match->games->get(2)?->playersOf(Side::Away));

        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('Spielbericht speichern', $this->report([]));
        self::assertResponseRedirects();
        $match = refresh($this->fixture->match);
        self::assertFalse($match->isPositionEmpty(Side::Away, 'Z'));
        self::assertSame(
            $this->fixture->away[2]->id->toRfc4122(),
            $match->games->get(2)?->playersOf(Side::Away)[0]?->id->toRfc4122(),
        );
    }

    #[Test]
    public function tkCorrectsReportAndSetsForfeit(): void
    {
        $this->enterAsUser();
        $this->client->loginUser(AppUserFactory::new()->tk()->create(['person' => PersonFactory::new([
            'firstName' => 'Theo',
            'lastName' => 'Kommission',
        ])]));

        $this->client->request('GET', $this->url());
        $this->client->clickLink('Bearbeiten');
        $this->client->submitForm('Spielbericht speichern', $this->report([1 => ['sets' => ['-5', '-5', '-5']]]));
        self::assertResponseRedirects();
        $match = refresh($this->fixture->match);
        self::assertSame([9, 1], [$match->homeGames, $match->awayGames]);
        self::assertNotNull($match->adminChangedAt);

        $this->client->request('GET', $this->url('/manage'));
        $this->client->submitForm('TK-Änderungen speichern', [
            'match_admin[status]' => 'forfeit_away',
            'match_admin[publicNote]' => 'Nicht spielberechtigter Spieler',
        ]);
        $this->client->followRedirect();

        $match = refresh($this->fixture->match);
        self::assertSame(MatchStatus::Forfeit, $match->status);
        self::assertSame([10, 0], [$match->homeGames, $match->awayGames]);
        self::assertSelectorTextContains('body', 'Forfait der Gastmannschaft');
        self::assertSelectorTextContains('body', 'Nicht spielberechtigter Spieler');
        self::assertSelectorTextContains('main', 'Geändert von Theo Kommission (TK) am 07.09.2027 23:00');
        self::assertSelectorTextContains('main', 'Erfasst von ', 'The first entry stays visible');
    }

    #[Test]
    public function onlyTheTkManagesTheMatchApartFromTheReport(): void
    {
        $this->client->request('GET', $this->url('/manage'));
        self::assertResponseRedirects();
        self::assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));

        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists(sprintf('a[href="%s"]', $this->url('/manage')));
        $this->client->request('GET', $this->url('/manage'));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->url('/manage'), ['match_admin' => ['status' => 'cancelled']]);
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorExists('form[name="match_report"]');
        self::assertSelectorNotExists('form[name="match_admin"]');
        $this->client->request('GET', $this->url());
        $this->client->clickLink('Spiel verwalten');
        self::assertSelectorTextSame('h2', 'Spiel verwalten');
        self::assertSelectorNotExists('form[name="match_report"]');
    }

    #[Test]
    public function tkReschedulesAndKeepsHistory(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/manage'));
        self::assertNoMissingTranslations($this->client);
        $this->client->submitForm('TK-Änderungen speichern', [
            'match_admin[scheduledAt]' => '2027-09-14T19:30',
            'match_admin[status]' => 'postponed',
        ]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', 'Verschoben vom 07.09.2027 20:00');
        self::assertSelectorTextContains('body', 'Dienstag, 14.09.2027, 19:30 Uhr');
        self::assertSame(MatchStatus::Postponed, refresh($this->fixture->match)->status);
    }

    #[Test]
    public function tkChoosesAmongAllActiveVenuesAndTheCurrentOne(): void
    {
        $other = ClubFactory::createOne(['shortName' => 'AAA', 'slug' => 'aaa']);
        $neutral = VenueFactory::createOne(['club' => $other, 'name' => 'Neutrale Halle']);
        $closed = VenueFactory::createOne(['club' => $other, 'name' => 'Alte Halle']);
        $closed->activate(false);
        save($closed);
        $current = $this->fixture->match->venue;
        self::assertNotNull($current);
        $current->activate(false);
        save($current);

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $crawler = $this->client->request('GET', $this->url() . '/manage');
        $select = $crawler->filter('select[name="match_admin[venue]"]');
        self::assertSame(['Heim', 'Gast', 'Weitere Spiellokale'], $select->filter('optgroup')->extract(['label']));
        self::assertStringContainsString('Halle Heim', $select->filter('option[selected]')->text(), 'no longer active');
        self::assertStringNotContainsString('Alte Halle', $select->text());
        self::assertMatchesRegularExpression(
            '/^Neutrale Halle \(AAA\), (Mo|Di|Mi|Do|Fr|Sa|So) \d\d:\d\d$/',
            $select->filter(sprintf('option[value="%s"]', $neutral->id->toRfc4122()))->text(),
        );

        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[venue]' => $neutral->id->toRfc4122()]);
        self::assertResponseRedirects();
        self::assertSame('Neutrale Halle', refresh($this->fixture->match)->venue?->name);
    }

    #[Test]
    public function tkSavesWithoutMovingTheMatch(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->client->request('GET', $this->url('/manage'));
        self::assertInputValueSame('match_admin[scheduledAt]', '2027-09-07T20:00');
        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[publicNote]' => 'Halle 2']);

        self::assertResponseRedirects();
        self::assertSame('2027-09-07 20:00', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d H:i'));
        self::assertSame(0, repository(MatchScheduleChange::class)->count());
    }

    #[Test]
    public function tkRemovesResult(): void
    {
        $this->enterAsUser();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->client->request('GET', $this->url('/manage'));
        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[status]' => 'scheduled']);

        $match = refresh($this->fixture->match);
        self::assertSame(MatchStatus::Scheduled, $match->status);
        self::assertCount(0, $match->games);
        self::assertNull($match->homeGames);
    }

    #[Test]
    public function reporterSetsTheDateTheMatchWasPlayed(): void
    {
        $this->client->loginUser($this->fixture->reporter());

        $this->client->request('GET', $this->url('/edit'));
        self::assertInputValueSame('match_report[playedAt]', '2027-09-07T20:00');
        $this->client->submitForm('Spielbericht speichern', [
            ...$this->report([]),
            'match_report[playedAt]' => '2027-09-06T19:30',
        ]);
        self::assertResponseRedirects($this->url());

        self::assertSame('2027-09-06 19:30', refresh($this->fixture->match)->scheduledAt?->format('Y-m-d H:i'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Verschoben vom 07.09.2027 20:00');
    }

    #[Test]
    public function datePlayedCannotBeInTheFuture(): void
    {
        $this->client->loginUser($this->fixture->reporter());

        $this->client->request('GET', $this->url('/edit'));
        $this->client->enableProfiler();
        $this->client->submitForm('Spielbericht speichern', [
            ...$this->report([]),
            'match_report[playedAt]' => '2027-09-08T20:00',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('body', 'Das Spiel kann nicht in der Zukunft stattgefunden haben.');
        self::assertFalse(refresh($this->fixture->match)->hasResult());
        self::assertSame(0, repository(MatchScheduleChange::class)->count());
    }

    #[Test]
    public function datePlayedIsRequired(): void
    {
        $this->client->loginUser($this->fixture->reporter());

        $this->client->request('GET', $this->url('/edit'));
        $this->client->enableProfiler();
        $this->client->submitForm('Spielbericht speichern', [...$this->report([]), 'match_report[playedAt]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('body', 'Bitte Datum und Zeit des Spiels angeben.');
    }

    #[Test]
    public function playerSelectGroupsRegularUsedAndOtherPlayersWithLicence(): void
    {
        $homeTeam = $this->fixture->match->homeTeam;
        \assert(null !== $homeTeam, description: 'home team');
        $season = $this->fixture->match->competition->season;
        $register = static fn(string $lastName, ?int $licence): Player => PlayerRegistrationFactory::createOne([
            'club' => $homeTeam->club,
            'season' => $season,
            'player' => null === $licence
                ? PlayerFactory::new(['person' => PersonFactory::new([
                    'firstName' => 'Erika',
                    'lastName' => $lastName,
                ])])
                : PlayerFactory::new([
                    'person' => PersonFactory::new(['firstName' => 'Erika', 'lastName' => $lastName]),
                ])->withLicenceNumber($licence),
        ])->player;
        $used = $register('Eingesetzt', 4711);
        $register('Ersatz', null);
        // The used player already played for the team in an earlier match.
        $earlier = new TeamMatch(
            $this->fixture->match->competition,
            $homeTeam,
            $this->fixture->match->awayTeam,
            new \DateTimeImmutable('2027-08-31 20:00'),
        );
        $earlier->lineUp(Side::Home, 'A', $used);
        save($earlier);

        $this->client->loginUser($this->fixture->reporter());
        $crawler = $this->client->request('GET', $this->url('/edit'));

        $select = $crawler->filter('select[name="match_report[lineup][A]"]');
        self::assertStringContainsString(
            'symfony--ux-autocomplete--autocomplete',
            (string) $select->attr('data-controller'),
        );
        $tomSelectOptions = json_decode(
            (string) $select->attr('data-symfony--ux-autocomplete--autocomplete-tom-select-options-value'),
            associative: true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($tomSelectOptions);
        self::assertSame(['text', 'licence'], $tomSelectOptions['searchField'] ?? null);
        self::assertSame(
            ['Stammspieler', 'Eingesetzte Spieler', 'Ersatzspieler', 'Sonstiges'],
            $select->filter('optgroup')->each(static fn($group): string => (string) $group->attr('label')),
        );
        self::assertSame(
            ['Eingesetzt, Erika (4711)'],
            $select
                ->filter('optgroup[label="Eingesetzte Spieler"] option')
                ->each(static fn($option): string => $option->text()),
        );
        self::assertSame(
            ['Ersatz, Erika'],
            $select
                ->filter('optgroup[label="Ersatzspieler"] option')
                ->each(static fn($option): string => $option->text()),
        );
        self::assertSame(
            ['Unbekannter Spieler', 'Nicht angetreten'],
            $select->filter('optgroup[label="Sonstiges"] option')->each(static fn($option): string => $option->text()),
        );
        self::assertCount(3, $select->filter('optgroup[label="Stammspieler"] option'));
        self::assertSame(
            '4711',
            $select->filter(sprintf('option[value="%s"]', $used->id->toRfc4122()))->attr('data-licence'),
        );
    }

    #[Test]
    public function openMatchOfAWithdrawnTeamStaysListedAndIsMarked(): void
    {
        $away = $this->fixture->match->awayTeam;
        \assert(null !== $away, description: 'away team');
        $away->withdraw(new \DateTimeImmutable('2027-09-01'));
        save($away);

        $group = $this->fixture->match->group;
        \assert(null !== $group, description: 'league match');
        $this->client->request('GET', '/group/' . $group->id->toRfc4122());
        self::assertSelectorTextContains('table.match-list', 'Gast 1 zurückgezogen');

        $this->client->request('GET', $this->url());
        self::assertSelectorTextContains('h1 .scoreboard__team--away', 'Gast 1 zurückgezogen');
        self::assertSelectorTextNotContains('h1 .scoreboard__team--home', 'zurückgezogen');
    }

    #[Test]
    public function cupFormHasTwoPlayersPerSideAndFixedDoubles(): void
    {
        $cup = new MatchFixture(cup: true, season: $this->fixture->match->competition->season);
        $this->client->loginUser($cup->reporter());

        $crawler = $this->client->request('GET', sprintf('/match/%s/edit', $cup->match->id));

        self::assertCount(4, $crawler->filter('select[name^="match_report[lineup]"]'));
        self::assertCount(0, $crawler->filter('select[name^="match_report[doubles]"]'));
        self::assertCount(5, $crawler->filter('select[name$="[outcome]"]'));
    }

    private function enterAsUser(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('Spielbericht speichern', $this->report([]));
        self::assertResponseRedirects();
    }

    /**
     * Report where the home team wins every game 3:0, unless given otherwise.
     *
     * @param array<int, array{sets?: list<string>, setScore?: string, outcome?: string}> $games
     *
     * @param array<string, string> $lineup position => player id or "unknown" (default: players in order)
     *
     * @return array<string, string>
     */
    private function report(array $games, array $lineup = []): array
    {
        $fields = [];
        $players = [...$this->fixture->home, ...$this->fixture->away];

        foreach (['A', 'B', 'C', 'X', 'Y', 'Z'] as $index => $position) {
            $fields["match_report[lineup][{$position}]"] = $lineup[$position] ?? $players[$index]->id->toRfc4122();
        }

        $fields['match_report[doubles][home1]'] = $this->fixture->home[0]->id->toRfc4122();
        $fields['match_report[doubles][home2]'] = $this->fixture->home[1]->id->toRfc4122();
        $fields['match_report[doubles][away1]'] = $this->fixture->away[0]->id->toRfc4122();
        $fields['match_report[doubles][away2]'] = 'unknown';

        for ($number = 1; $number <= 10; ++$number) {
            $game = $games[$number] ?? ['sets' => ['3', '3', '3']];

            for ($set = 1; $set <= 5; ++$set) {
                $fields[sprintf('match_report[games][%d][set%d]', $number, $set)] = $game['sets'][$set - 1] ?? '';
            }

            $fields["match_report[games][{$number}][setScore]"] = $game['setScore'] ?? '';
            $fields["match_report[games][{$number}][outcome]"] = $game['outcome'] ?? '';
        }

        return $fields;
    }

    private function url(string $suffix = ''): string
    {
        return sprintf('/match/%s%s', $this->fixture->match->id, $suffix);
    }
}
