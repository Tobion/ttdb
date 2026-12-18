<?php

declare(strict_types=1);

namespace App\Tests\Functional\Tournament;

use App\Domain\Tournament\CategoryAssignment;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Factory\AppUserFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use App\Tests\Support\TournamentFixture;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

/**
 * Who enters and changes a tournament group's results when (SPEC §2.3): live entry until 12 hours after the date,
 * 30 minutes for the user who completed them, afterwards a group without results only as a whole, else the TK.
 * A group of three players (three games) on 20.09.2027 at 19:30: live until 21.09.2027 07:30.
 */
#[ResetDatabase]
final class GroupResultEntryTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;
    private TournamentGroup $group;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-09-20 20:00');
        $this->client = static::createClient();
        $fixture = new TournamentFixture(['Alpha' => [9, 8], 'Beta' => [7]]);
        $group = new TournamentGroup($fixture->rounds[1], $fixture->categories[1], 'Gruppe 1');

        foreach (['Alpha 1', 'Beta 1', 'Alpha 2'] as $name) {
            $entry = new TournamentEntry(
                $fixture->tournament,
                $fixture->players[$name],
                new \DateTimeImmutable('2027-09-01'),
                null,
            );
            $entry->assignCategory($fixture->categories[1], CategoryAssignment::Automatic);
            $group->add(save($entry));
        }

        $group->schedule(new \DateTimeImmutable('2027-09-20 19:30'), null, null);
        $group->publish(new \DateTimeImmutable('2027-09-10'));
        $this->group = save($group);
    }

    #[Test]
    public function liveEntryInStepsThen30MinutesForTheUserWhoCompletedIt(): void
    {
        $first = AppUserFactory::createOne();
        $second = AppUserFactory::createOne();

        // During the evening: one game at a time, by different people, also changing an entered game.
        $this->client->loginUser($first);
        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/edit'));
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('main .hint', 'Bis 21.09.2027 07:30 Uhr können alle Spiele eingetragen');
        $this->save([1 => '3:1']);
        self::assertResponseRedirects($this->url());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Die Resultate wurden gespeichert.');
        self::assertSelectorTextContains('main', 'Vorläufige Tabelle');

        self::mockTime('2027-09-20 20:10');
        $this->client->loginUser($second);
        $this->save([1 => '3:2', 2 => '0:3']);
        self::assertResponseRedirects($this->url());
        self::assertSame([[3, 2], [0, 3]], $this->results());

        // The save that completes the group: 30 minutes for that user.
        self::mockTime('2027-09-20 20:20');
        $this->save([3 => '3:0']);
        $this->client->followRedirect();
        self::assertSelectorTextContains(
            '.alert--success',
            'Die Resultate wurden gespeichert und sind vollständig. Du kannst sie bis 20:50 Uhr noch ändern.',
        );
        self::assertSelectorTextSame('main .actions a[href$="/edit"]', 'Bearbeiten (bis 20:50)');
        self::assertSelectorTextContains('main', 'Erfasst von ' . $second->person->fullName . ' am 20.09.2027 20:20');

        // Nobody else, although still within the 12 hours.
        $this->client->loginUser($first);
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists('main .actions a[href$="/edit"]');
        $this->client->request('GET', $this->url('/edit'));
        self::assertResponseStatusCodeSame(403);

        // The user who completed it changes a game – the window doesn't restart – but can't leave it incomplete.
        self::mockTime('2027-09-20 20:40');
        $this->client->loginUser($second);
        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorTextContains('main .hint', 'Du kannst die Resultate bis 20:50 Uhr ändern');
        $this->save([1 => '1:3']);
        self::assertResponseRedirects($this->url());
        self::assertSame('2027-09-20 20:20', refresh($this->group)->enteredAt?->format('Y-m-d H:i'));
        $this->save([2 => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'es fehlt noch 1 Spiel');

        // A save after the 30 minutes: a message, nothing changed.
        $this->client->request('GET', $this->url('/edit'));
        $form = $this->client->getCrawler()->selectButton('Resultate speichern')->form();
        self::mockTime('2027-09-20 20:50');
        $this->client->submit($form, [$this->field(3) => '0:3']);
        self::assertResponseRedirects($this->url());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Die Frist für Änderungen ist abgelaufen.');
        self::assertSame([[1, 3], [0, 3], [3, 0]], $this->results());

        // The TK corrects at any time.
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorTextContains('main .hint', 'Als TK');
        $this->save([3 => '0:3']);
        self::assertResponseRedirects($this->url());
        self::assertNotNull(refresh($this->group)->adminChangedAt);
    }

    #[Test]
    public function aChangeByTheTkEndsTheWindow(): void
    {
        $user = AppUserFactory::createOne();
        $this->client->loginUser($user);
        $this->save([1 => '3:1', 2 => '3:1', 3 => '3:1']);

        self::mockTime('2027-09-20 20:05');
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->save([1 => '3:2']);

        $this->client->loginUser($user);
        $this->client->request('GET', $this->url('/edit'));
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function after12HoursAGroupWithoutResultsIsEnteredAsAWhole(): void
    {
        self::mockTime('2027-09-21 08:00');
        $user = AppUserFactory::createOne();
        $this->client->loginUser($user);
        $this->client->request('GET', $this->url());
        self::assertSelectorTextSame('main .actions a[href$="/edit"]', 'Resultate erfassen');
        $this->client->request('GET', $this->url('/edit'));
        self::assertSelectorTextContains('main .hint', 'nur noch vollständig erfasst werden');

        $this->save([1 => '3:1']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main form', 'es fehlen noch 2 Spiele');
        self::assertSame([], $this->results());

        $this->save([1 => '3:1', 2 => '3:1', 3 => '1:3']);
        self::assertResponseRedirects($this->url());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--success', 'Du kannst sie bis 08:30 Uhr noch ändern.');
    }

    #[Test]
    public function after12HoursAPartlyEnteredGroupIsCompletedByTheTk(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
        $this->save([1 => '3:1']);

        // Loaded during the evening, saved the next morning: a message, nothing changed.
        $this->client->request('GET', $this->url('/edit'));
        $form = $this->client->getCrawler()->selectButton('Resultate speichern')->form();
        self::mockTime('2027-09-21 07:30');
        $this->client->submit($form, [$this->field(2) => '3:0']);
        self::assertResponseRedirects($this->url());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'Die Resultate können nicht mehr geändert werden.');
        self::assertSelectorNotExists('main .actions a[href$="/edit"]');
        self::assertSame([[3, 1]], $this->results());
        self::assertSelectorNotExists('.scoresheet-upload');

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->save([2 => '3:0', 3 => '3:0']);
        self::assertResponseRedirects($this->url());
        self::assertSame([[3, 1], [3, 0], [3, 0]], $this->results());
        self::assertNull(refresh($this->group)->enteredAt, 'Completed by the TK: no 30 minutes for anybody');
    }

    #[Test]
    public function savesOfSeveralPeopleKeepEachOthersGames(): void
    {
        $first = AppUserFactory::createOne();
        $second = AppUserFactory::createOne();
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
        $first = AppUserFactory::createOne();
        $this->client->loginUser($first);
        $this->client->request('GET', $this->url('/edit'));
        $stale = $this->client->getCrawler()->selectButton('Resultate speichern')->form();

        $this->client->loginUser(AppUserFactory::createOne());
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
        $first = AppUserFactory::createOne();
        $this->client->loginUser($first);
        $this->client->request('GET', $this->url('/edit'));
        $stale = $this->client->getCrawler()->selectButton('Resultate speichern')->form();

        $this->client->loginUser(AppUserFactory::createOne());
        $this->save([1 => '3:1']);

        $this->client->loginUser($first);
        $this->client->submit($stale, [$this->field(1) => '3:1']);
        self::assertResponseRedirects($this->url());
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
