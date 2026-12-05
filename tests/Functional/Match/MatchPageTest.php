<?php

declare(strict_types=1);

namespace App\Tests\Functional\Match;

use App\Domain\Match\MatchStatus;
use App\Entity\MatchScheduleChange;
use App\Factory\AppUserFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

final class MatchPageTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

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
        self::assertSelectorTextContains('h1', 'Heim 1 : Gast 1');
        self::assertSelectorTextContains('body', 'Dienstag, 07.09.2027, 20:00 Uhr');
        self::assertSelectorTextContains('body', 'Noch kein Resultat erfasst.');
        self::assertSelectorNotExists('a[href$="/edit"]');

        $this->client->request('GET', $this->url('/edit'));
        self::assertResponseRedirects('/login');
    }

    #[Test]
    public function loggedInUserEntersReport(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());

        $this->client->request('GET', $this->url());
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
        self::assertSelectorTextContains('h1', '9 : 1');
        self::assertSelectorTextContains('table.games', '11:5');
        self::assertSelectorTextContains('table.games', '12:10');
        self::assertSelectorTextContains('table.games', 'Unbekannter Spieler (wo)');
        self::assertSelectorTextContains('table.lineup', 'Spieler, Heim1');
        self::assertSelectorTextContains('body', 'Bälle: 274:96');
        self::assertSelectorNotExists('a[href$="/edit"]', 'A result can only be changed by the TK.');

        $this->client->request('GET', $this->url('/edit'));
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function showsValidationErrorsPerGame(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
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
        self::assertStringContainsString('Ein Spieler kann nur einmal aufgestellt werden.', $page);
        self::assertFalse(refresh($this->fixture->match)->hasResult());
    }

    #[Test]
    public function tkCorrectsReportAndSetsForfeit(): void
    {
        $this->enterAsUser();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->client->request('GET', $this->url());
        $this->client->clickLink('Bearbeiten');
        $this->client->submitForm('Spielbericht speichern', $this->report([1 => ['sets' => ['-5', '-5', '-5']]]));
        self::assertResponseRedirects();
        $match = refresh($this->fixture->match);
        self::assertSame([9, 1], [$match->homeGames, $match->awayGames]);
        self::assertNotNull($match->adminChangedAt);

        $this->client->request('GET', $this->url('/edit'));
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
    }

    #[Test]
    public function tkReschedulesAndKeepsHistory(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->client->enableProfiler();
        $this->client->request('GET', $this->url('/edit'));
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
    public function tkSavesWithoutMovingTheMatch(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->client->request('GET', $this->url('/edit'));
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

        $this->client->request('GET', $this->url('/edit'));
        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[status]' => 'scheduled']);

        $match = refresh($this->fixture->match);
        self::assertSame(MatchStatus::Scheduled, $match->status);
        self::assertCount(0, $match->games);
        self::assertNull($match->homeGames);
    }

    #[Test]
    public function cupFormHasTwoPlayersPerSideAndFixedDoubles(): void
    {
        $cup = new MatchFixture(cup: true, season: $this->fixture->match->competition->season);
        $this->client->loginUser(AppUserFactory::createOne());

        $crawler = $this->client->request('GET', sprintf('/match/%s/edit', $cup->match->id));

        self::assertCount(4, $crawler->filter('select[name^="match_report[lineup]"]'));
        self::assertCount(0, $crawler->filter('select[name^="match_report[doubles]"]'));
        self::assertCount(5, $crawler->filter('select[name$="[outcome]"]'));
    }

    private function enterAsUser(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());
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

            foreach (array_values($game['sets'] ?? []) as $index => $set) {
                $fields[sprintf('match_report[games][%d][set%d]', $number, $index + 1)] = $set;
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
