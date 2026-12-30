<?php

declare(strict_types=1);

namespace App\Tests\Functional\Tournament;

use App\Domain\Match\GameResult;
use App\Domain\Match\Side;
use App\Domain\Tournament\CategoryAssignment;
use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\GameOrder;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Factory\AppUserFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use App\Tests\Support\ResultMail;
use App\Tests\Support\TournamentFixture;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

/**
 * Who enters and changes a tournament group's results when (SPEC §2.3): anybody, also partly, until the later of
 * 24 hours after the date and 30 minutes after the first entry; once complete 30 minutes after completing; then
 * the TK. A group of three players (three games) on 20.09.2027 at 19:30: open until 21.09.2027 19:30.
 */
#[ResetDatabase]
final class GroupResultEntryTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;
    private TournamentFixture $fixture;
    private TournamentGroup $group;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-09-20 20:00');
        $this->client = static::createClient();
        $this->fixture = new TournamentFixture(['Alpha' => [9, 8, 7], 'Beta' => [7], 'Gamma' => []]);
        $group = new TournamentGroup($this->fixture->rounds[1], $this->fixture->categories[1], 'Gruppe 1');

        foreach (['Alpha 1', 'Beta 1', 'Alpha 2'] as $name) {
            $entry = new TournamentEntry(
                $this->fixture->tournament,
                $this->fixture->players[$name],
                new \DateTimeImmutable('2027-09-01'),
                null,
            );
            $entry->assignCategory($this->fixture->categories[1], CategoryAssignment::Automatic);
            $group->add(save($entry));
        }

        $group->schedule(new \DateTimeImmutable('2027-09-20 19:30'), null, null);
        $group->publish(new \DateTimeImmutable('2027-09-10'));
        $this->group = save($group);
    }

    #[Test]
    public function onlyThePlayersTheirClubAdminsAndTheTkEnterResults(): void
    {
        $url = '/tournament-group/' . $this->group->id->toRfc4122();
        $players = $this->fixture->players;

        foreach ([
            'player' => AppUserFactory::createOne(['person' => $players['Beta 1']->person]),
            'club admin' => $this->fixture->admins['Beta'],
            'TK' => AppUserFactory::new()->tk()->create(),
        ] as $who => $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', $url);
            self::assertSelectorExists('.actions a[href$="/edit"]', $who);
            $this->client->request('GET', $url . '/edit');
            self::assertSelectorExists('form[name="group_result"]', $who);
        }

        foreach ([
            'no player' => AppUserFactory::createOne(),
            'player of the club, not of the group' => AppUserFactory::createOne([
                'person' => $players['Alpha 3']->person,
            ]),
            'admin of another club' => $this->fixture->admins['Gamma'],
        ] as $who => $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', $url);
            self::assertSelectorNotExists('.actions a[href$="/edit"]', $who);
            $this->client->request('GET', $url . '/edit');
            self::assertResponseRedirects($url, message: $who);
            $this->client->request('POST', $url . '/edit');
            self::assertResponseStatusCodeSame(403, $who);
            $this->client->request('POST', $url . '/scoresheet');
            self::assertResponseStatusCodeSame(403, $who);
        }
    }

    #[Test]
    public function liveEntryThenCompletionLeaves30Minutes(): void
    {
        $first = $this->fixture->reporter();
        $second = $this->fixture->reporter();

        // During the evening: one game at a time, by different people, also changing an entered game.
        $this->client->loginUser($first);
        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/edit'));
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('main .hint', 'Bis 21.09.2027 19:30 Uhr können die Resultate eingetragen');
        $this->save([1 => '3:1']);
        self::assertResponseRedirects($this->url());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Änderungen sind bis 21.09.2027 19:30 Uhr möglich.');
        self::assertSelectorTextContains('main', 'Vorläufige Tabelle');
        self::assertSelectorTextSame('main .actions a[href$="/edit"]', 'Bearbeiten (bis 21.09. 19:30)');

        self::mockTime('2027-09-20 20:10');
        $this->client->loginUser($second);
        $this->save([1 => '3:2', 2 => '0:3']);
        self::assertResponseRedirects($this->url());
        self::assertSame([[3, 2], [0, 3]], $this->results());

        // Complete: 30 minutes from now on, no longer the 24 hours.
        self::mockTime('2027-09-20 20:20');
        $this->save([3 => '3:0']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Änderungen sind bis 20.09.2027 20:50 Uhr möglich.');
        self::assertSelectorTextSame('main .actions a[href$="/edit"]', 'Bearbeiten (bis 20.09. 20:50)');
        self::assertSelectorTextContains('main', 'Erfasst von ' . $first->person->fullName . ' am 20.09.2027 20:00');

        // Anybody changes a game within the 30 minutes; a change doesn't restart them.
        self::mockTime('2027-09-20 20:40');
        $this->client->loginUser($first);
        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorTextContains(
            'main .hint',
            'Alle Resultate sind erfasst. Korrekturen sind bis 20.09.2027 20:50 Uhr möglich',
        );
        $this->save([1 => '1:3']);
        self::assertResponseRedirects($this->url());
        self::assertSame('2027-09-20 20:20', refresh($this->group)->completedAt?->format('Y-m-d H:i'));

        // A save after the 30 minutes: a message, nothing changed.
        $this->client->request('GET', $this->url('/edit'));
        $form = $this->client->getCrawler()->selectButton('Resultate speichern')->form();
        self::mockTime('2027-09-20 20:50');
        $this->client->submit($form, [$this->field(3) => '0:3']);
        self::assertResponseRedirects($this->url());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Die Resultate können nicht mehr geändert werden');
        self::assertSelectorNotExists('main .actions a[href$="/edit"]');
        self::assertSame([[1, 3], [0, 3], [3, 0]], $this->results());
        $this->client->request('GET', $this->url('/edit'));
        self::assertResponseStatusCodeSame(403);

        // The TK corrects at any time.
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorExists('form[name="group_result"]');
        self::assertSelectorTextNotContains('main', 'Korrekturen', 'no deadline for the TK');
        $this->save([3 => '0:3']);
        self::assertResponseRedirects($this->url());
        self::assertNotNull(refresh($this->group)->adminChangedAt);
    }

    #[Test]
    public function emptyingAGameReopensTheGroupUntilThe24Hours(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->save([1 => '3:1', 2 => '3:1', 3 => '3:1']);

        self::mockTime('2027-09-20 20:20');
        $this->save([2 => '']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'bis 21.09.2027 19:30 Uhr');

        // Completed again: 30 minutes from then.
        self::mockTime('2027-09-20 22:00');
        $this->save([2 => '1:3']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'bis 20.09.2027 22:30 Uhr');
    }

    #[Test]
    public function aChangeByTheTkDoesNotCloseTheGroup(): void
    {
        $user = $this->fixture->reporter();
        $this->client->loginUser($user);
        $this->save([1 => '3:1', 2 => '3:1', 3 => '3:1']);

        self::mockTime('2027-09-20 20:05');
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->save([1 => '3:2']);

        self::mockTime('2027-09-20 20:10');
        $this->client->loginUser($user);
        $this->save([1 => '3:0']);
        self::assertResponseRedirects($this->url());
    }

    #[Test]
    public function theFormHasAScorePadForTouchDevices(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', $this->url('/edit'));
        self::assertNoMissingTranslations($this->client);

        // As in the match report form (MatchPageTest), with the players' names instead of a label.
        $pad = $crawler->filter('form[name="group_result"] [data-controller="set-columns game-state score-pad"]');
        self::assertSame('3', $pad->attr('data-game-state-sets-to-win-value'));
        self::assertSame('Satz für %name%', $pad->attr('data-score-pad-side-text-value'));
        self::assertCount(3, $pad->filter('tr[data-game-state-target="game"][data-score-pad-target="game"]'));
        self::assertCount(3, $pad->filter('table.games--compact tr[data-action] .games__tally'));
        self::assertCount(20, $pad->filter('[popover] [data-score-pad-target="result"]'));
        self::assertCount(2, $pad->filter('details.set-alternatives [data-action^="score-pad#"][hidden]'));

        $player = $this->group->atPosition(1)->player->person;
        $names = $pad->filter(sprintf('[data-home-name="%s"]', $player->fullName));
        self::assertGreaterThan(0, $names->count());
        self::assertStringContainsString($player->sortName, $names->text());
    }

    #[Test]
    public function aLateFirstEntryOpens30Minutes(): void
    {
        self::mockTime('2027-09-23 10:00');
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url());
        self::assertSelectorTextSame('main .actions a[href$="/edit"]', 'Resultate erfassen');
        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorTextContains('main .hint', 'Nach dem ersten gespeicherten Resultat bleiben 30 Minuten');

        // Partly, in several saves – by anybody.
        $this->save([1 => '3:1']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Änderungen sind bis 23.09.2027 10:30 Uhr möglich.');
        self::mockTime('2027-09-23 10:20');
        $this->client->loginUser($this->fixture->reporter());
        $this->save([2 => '3:1', 3 => '1:3']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Änderungen sind bis 23.09.2027 10:50 Uhr möglich.');

        self::mockTime('2027-09-23 10:50');
        $this->client->request('GET', $this->url('/edit'));
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function anIncompleteGroupAfterItsDeadlineIsCompletedByTheTk(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->save([1 => '3:1']);

        // Loaded during the evening, saved after the 24 hours: a message, nothing changed.
        $this->client->request('GET', $this->url('/edit'));
        $form = $this->client->getCrawler()->selectButton('Resultate speichern')->form();
        self::mockTime('2027-09-21 19:30');
        $this->client->submit($form, [$this->field(2) => '3:0']);
        self::assertResponseRedirects($this->url());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Die Resultate können nicht mehr geändert werden');
        self::assertSelectorNotExists('main .actions a[href$="/edit"]');
        self::assertSelectorNotExists('.scoresheet-upload');
        self::assertSame([[3, 1]], $this->results());

        // Completed by the TK: nothing opens for users.
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->save([2 => '3:0', 3 => '3:0']);
        self::assertResponseRedirects($this->url());
        self::assertSame([[3, 1], [3, 0], [3, 0]], $this->results());
        self::assertNull(refresh($this->group)->completedAt);
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url('/edit'));
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function theFormKeepsADraftOnTheDevice(): void
    {
        $this->client->loginUser($this->fixture->reporter());
        $this->client->request('GET', $this->url('/edit'));

        $form = $this->client->getCrawler()->filter('form[name="group_result"]');
        self::assertStringContainsString('form-draft offline', (string) $form->attr('data-controller'));
        self::assertSame('group_result:' . $this->group->id->toRfc4122(), $form->attr('data-form-draft-key-value'));
        self::assertSelectorTextContains('[data-form-draft-target="notice"]', '«Resultate speichern»');
        // The draft keeps the games as loaded too (conflicts with games others saved meanwhile).
        self::assertSelectorExists('form[name="group_result"] input[type="hidden"][name="group_result[loaded]"]');
        self::assertSelectorExists('input[name="group_result[_token]"][value="csrf-token"]');
    }

    #[Test]
    public function savesOfSeveralPeopleKeepEachOthersGames(): void
    {
        $first = $this->fixture->reporter();
        $second = $this->fixture->reporter();
        $this->client->loginUser($first);
        $this->client->request('GET', $this->url('/edit'));
        $stale = $this->client->getCrawler()->selectButton('Resultate speichern')->form();

        // Meanwhile somebody else enters game 2.
        $this->client->loginUser($second);
        $this->save([2 => '0:3']);

        // The form loaded before still has game 2 empty: only the changed game 1 is saved.
        $this->client->loginUser($first);
        $this->client->submit($stale, [$this->field(1) => '3:1']);
        self::assertResponseRedirects($this->url());
        self::assertSame([[3, 1], [0, 3]], $this->results());
    }

    #[Test]
    public function aGameChangedMeanwhileByOthersIsAConflict(): void
    {
        $first = $this->fixture->reporter();
        $this->client->loginUser($first);
        $this->client->request('GET', $this->url('/edit'));
        $stale = $this->client->getCrawler()->selectButton('Resultate speichern')->form();

        $this->client->loginUser($this->fixture->reporter());
        $this->save([1 => '3:1']);

        // Both entered game 1, differently: nothing saved, the current value shown with an error; game 2 kept.
        $this->client->loginUser($first);
        $this->client->submit($stale, [$this->field(1) => '1:3', $this->field(2) => '3:2']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.row-error', 'Inzwischen von jemand anderem geändert');
        self::assertInputValueSame($this->field(1), '3:1');
        self::assertInputValueSame($this->field(2), '3:2');
        self::assertSame([[3, 1]], $this->results());

        // Checked and saved again: now it applies.
        $this->client->submitForm('Resultate speichern', [$this->field(1) => '1:3']);
        self::assertResponseRedirects($this->url());
        self::assertSame([[1, 3], [3, 2]], $this->results());
    }

    #[Test]
    public function theSameResultEnteredTwiceIsNoConflict(): void
    {
        $first = $this->fixture->reporter();
        $this->client->loginUser($first);
        $this->client->request('GET', $this->url('/edit'));
        $stale = $this->client->getCrawler()->selectButton('Resultate speichern')->form();

        $this->client->loginUser($this->fixture->reporter());
        $this->save([1 => '3:1']);

        $this->client->loginUser($first);
        $this->client->submit($stale, [$this->field(1) => '3:1']);
        self::assertResponseRedirects($this->url());
    }

    #[Test]
    public function thePlayersAreToldOnceWhenTheGroupIsComplete(): void
    {
        $user = AppUserFactory::createOne(['person' => $this->group->atPosition(1)->player->person]);
        $this->client->loginUser($user);
        $this->save([1 => '3:1', 2 => '3:0']);
        self::assertEmailCount(0);

        $this->save([3 => '1:3']);
        self::assertEmailCount(1);
        $email = ResultMail::assertSentTo(
            [$this->group->atPosition(2)->player->person, $this->group->atPosition(3)->player->person],
            'Resultate vollständig: Kategorie 1, Gruppe 1 vom 20.09.2027',
            self::getMailerEvent(),
        );
        $url = $this->url();

        foreach ([
            "Kategorie 1, Gruppe 1\nRanglistenturnier, 1. Runde\n20.09.2027 19:30 Uhr\n",
            $url . "\n",
        ] as $expected) {
            self::assertEmailTextBodyContains($email, $expected);
        }

        self::assertMatchesRegularExpression(
            '/^1\. .+: Siege \d, Sätze \d:\d, Punkte \d+$/m',
            (string) $email->getTextBody(),
        );
        self::assertMatchesRegularExpression('/^\d Alpha – \d (Alpha|Beta) \d:\d$/m', (string) $email->getTextBody());
        self::assertEmailHtmlBodyContains($email, $url . '"');

        // A change, and completing it again after emptying a game: no other e-mail.
        $this->save([1 => '3:2']);
        self::assertEmailCount(1);
        $this->save([1 => '']);
        $this->save([1 => '3:0']);
        self::assertEmailCount(1);
    }

    #[Test]
    public function thePlayersAreToldWhenTheTkCompletesTheGroup(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->save([1 => '3:1', 2 => '3:0', 3 => '3:0']);

        self::assertEmailCount(1);
        ResultMail::assertSentTo(
            [
                $this->group->atPosition(1)->player->person,
                $this->group->atPosition(2)->player->person,
                $this->group->atPosition(3)->player->person,
            ],
            'Resultate vollständig: Kategorie 1, Gruppe 1 vom 20.09.2027',
            self::getMailerEvent(),
        );
    }

    #[Test]
    public function onlyTheTkManagesTheGroupApartFromTheResults(): void
    {
        $this->client->request('GET', $this->url('/manage'));
        self::assertResponseRedirects();
        self::assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));

        $player = AppUserFactory::createOne(['person' => $this->group->atPosition(1)->player->person]);
        $this->client->loginUser($player);
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists(sprintf('a[href="%s"]', $this->url('/manage')));

        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, $this->url('/manage'));
            self::assertResponseStatusCodeSame(403);
        }

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorExists('form[name="group_result"]');
        self::assertSelectorNotExists('form[name="group_admin"]');
        $this->client->request('GET', $this->url());
        $this->client->clickLink('Gruppe verwalten');
        self::assertSelectorTextContains('h1', 'Gruppe verwalten');
        self::assertSelectorNotExists('form[name="group_result"]');
    }

    #[Test]
    public function thePlayersAreToldWhenAStatusCompletesTheGroup(): void
    {
        // Only the game between two of the players is entered, the third didn't turn up.
        $absent = $this->group->atPosition(3);

        foreach (GameOrder::pairs(3) as $index => [$home, $away]) {
            if (3 === $home || 3 === $away) {
                continue;
            }

            $this->group->recordGame($index + 1, $home, $away, GameResult::walkover(Side::Home, 3));
        }

        save($this->group);

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $status = 'group_admin[statuses][' . $absent->id->toRfc4122() . ']';

        // Saved again, nothing changes: no other e-mail.
        foreach (['completed', 'saved again'] as $step) {
            $this->client->request('GET', $this->url('/manage'));
            $this->client->submitForm('TK-Änderungen speichern', [$status => EntryStatus::Excused->value]);
            self::assertResponseRedirects($this->url());
            self::assertEmailCount(1, message: $step);
        }
    }

    #[Test]
    public function nobodyIsToldOnceTheSeasonIsOver(): void
    {
        self::mockTime(
            $this->group
                ->round
                ->competition
                ->season
                ->endsOn
                ->modify('+1 day'),
        );
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->save([1 => '3:1', 2 => '3:0', 3 => '3:0']);

        self::assertCount(3, $this->results());
        self::assertEmailCount(0);
    }

    /**
     * Opens the form and saves the given set results (game number => "3:1", "" empties the game).
     *
     * @param array<int, string> $games
     */
    private function save(array $games): void
    {
        $this->client->request('GET', $this->url('/edit'));
        $fields = [];

        foreach ($games as $number => $score) {
            $fields[$this->field($number)] = $score;
        }

        $this->client->submitForm('Resultate speichern', $fields);
    }

    /**
     * @return list<array{int, int}> the stored games' sets by game number
     */
    private function results(): array
    {
        $results = [];

        foreach (refresh($this->group)->games as $game) {
            $results[$game->number] = [$game->homeSets, $game->awaySets];
        }

        ksort($results);

        return array_values($results);
    }

    private function field(int $number): string
    {
        return sprintf('group_result[games][%d][setScore]', $number);
    }

    private function url(string $suffix = ''): string
    {
        return '/tournament-group/' . $this->group->id->toRfc4122() . $suffix;
    }
}
