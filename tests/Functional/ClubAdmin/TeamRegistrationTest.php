<?php

declare(strict_types=1);

namespace App\Tests\Functional\ClubAdmin;

use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Team;
use App\Entity\Venue;
use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Factory\VenueFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

#[ResetDatabase]
final class TeamRegistrationTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private Club $club;
    private Competition $league;
    private Competition $cup;
    private Venue $venue;
    private Person $captain;

    /** @var list<Player> */
    private array $players = [];

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-07-15 10:00');
        $this->client = static::createClient();
        $season = SeasonFactory::new()->forYear(2027)->current()->create();
        $this->club = ClubFactory::createOne(['slug' => 'muster', 'shortName' => 'Muster']);
        $this->venue = VenueFactory::createOne(['club' => $this->club]);
        $this->league = CompetitionFactory::createOne(['season' => $season]);
        $this->cup = CompetitionFactory::new()->cup()->create(['season' => $season]);

        foreach (range(start: 1, end: 6) as $i) {
            $this->players[] = PlayerRegistrationFactory::createOne([
                'club' => $this->club,
                'season' => $season,
            ])->player;
        }

        $this->captain = $this->players[5]->person;
        $this->client->loginUser(AppUserFactory::new()->adminOf($this->club)->create());
    }

    #[Test]
    public function tournamentsHaveNoTeamRegistration(): void
    {
        $tournament = CompetitionFactory::new()->tournament()->create([
            'season' => $this->league->season,
            'name' => 'Ranglistenturnier',
        ]);

        $this->client->request('GET', '/club-admin/muster/teams');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', $this->league->name);
        self::assertSelectorTextNotContains('main', 'Ranglistenturnier');
        self::assertSelectorNotExists(sprintf('a[href$="/teams/new/%s"]', $tournament->id->toRfc4122()));

        $this->client->request('GET', '/club-admin/muster/teams/new/' . $tournament->id->toRfc4122());
        self::assertResponseStatusCodeSame(404);

        // The overview counts the tournament's entries in its own card, not among the teams
        $crawler = $this->client->request('GET', '/club-admin/muster');
        $cards = $crawler->filter('.stat-cards > div');
        $teams = $cards->reduce(static fn($card): bool => 'Mannschaften' === $card->filter('dt')->text());
        self::assertStringNotContainsString('Ranglistenturnier', $teams->text());
        $tournaments = $cards->reduce(static fn($card): bool => 'Turniere' === $card->filter('dt')->text());
        self::assertSame('Turniere Ranglistenturnier: keine angemeldet', $tournaments->text());
    }

    #[Test]
    public function registersTeamsWithChosenNumbers(): void
    {
        // The second team is entered first: numbering does not depend on the order of entry.
        $this->client->request('GET', '/club-admin/muster/teams');
        $this->client->clickLink('Mannschaftsmeisterschaft: Mannschaft anmelden');
        self::assertInputValueSame('team[number]', '1');
        $this->client->submitForm('Speichern', $this->leagueFields(2, [3, 4, 5]));

        self::assertResponseRedirects('/club-admin/muster/teams?season=zh-2027-28');
        $second = $this->team(2);
        self::assertSame('Muster 2', $second->name);
        self::assertSame($this->ids([3, 4, 5]), self::playerIds($second));
        self::assertTrue($second->captain?->id->equals($this->captain->id));
        self::assertTrue($second->venue?->id->equals($this->venue->id));

        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        self::assertInputValueSame('team[number]', '3');
        $this->client->submitForm('Speichern', $this->leagueFields(1, [0, 1, 2]));
        self::assertResponseRedirects();
        self::assertSame($this->ids([0, 1, 2]), self::playerIds($this->team(1)));

        // The list shows the players as "First Last, First Last".
        $this->client->request('GET', '/club-admin/muster/teams');
        self::assertSelectorTextContains('main', implode(', ', array_map(
            static fn(Player $player): string => $player->person->fullName,
            [$this->players[3], $this->players[4], $this->players[5]],
        )));
    }

    #[Test]
    public function theCaptainIsAPlayerOfTheClub(): void
    {
        $other = PlayerRegistrationFactory::createOne(['season' => $this->league->season])->player->person;
        $crawler = $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $expected = array_map(static fn(Player $player): string => $player->person->id->toRfc4122(), $this->players);
        self::assertEqualsCanonicalizing(['', ...$expected], self::captainChoices($crawler));

        $form = $crawler->selectButton('Speichern')->form();
        $form->disableValidation();
        $form->setValues([...$this->leagueFields(1, [0, 1, 2]), 'team[captain]' => $other->id->toRfc4122()]);
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, TeamFactory::repository()->count());
    }

    #[Test]
    public function aCaptainSetByTheTkStaysWhenTheClubEditsTheTeam(): void
    {
        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $this->client->submitForm('Speichern', $this->leagueFields(1, [0, 1, 2]));
        $team = $this->team(1);
        $outsider = PersonFactory::createOne();
        $team->changeContact($outsider, $team->venue);
        save($team);

        $crawler = $this->client->request('GET', sprintf('/club-admin/muster/teams/%s/edit', $team->id));
        self::assertCount(8, self::captainChoices($crawler), 'none, six players and the current captain');
        $this->client->submitForm('Speichern', ['team[number]' => '2']);
        self::assertResponseRedirects();
        self::assertTrue($this->team(2)->captain?->id->equals($outsider->id));
    }

    #[Test]
    public function allFieldsAreRequired(): void
    {
        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $this->client->submitForm('Speichern', ['team[number]' => '']);

        self::assertResponseStatusCodeSame(422);
        $page = (string) $this->client->getResponse()->getContent();
        self::assertSame(3, substr_count($page, needle: 'Bitte einen Spieler wählen.'));
        self::assertStringContainsString('Bitte ein Spiellokal wählen.', $page);
        self::assertStringContainsString('Bitte einen Captain wählen.', $page);
        self::assertStringContainsString('Dieser Wert sollte nicht null sein.', $page);
        self::assertSame(0, TeamFactory::repository()->count());
    }

    #[Test]
    public function numberMustBeFree(): void
    {
        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $this->client->submitForm('Speichern', $this->leagueFields(1, [0, 1, 2]));
        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $this->client->submitForm('Speichern', $this->leagueFields(1, [3, 4, 5]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Die Nummer ist bereits vergeben (Muster 1).');
        self::assertSame(1, TeamFactory::repository()->count());
    }

    #[Test]
    public function renumberingChangesTheName(): void
    {
        $team = TeamFactory::createOne([
            'competition' => $this->league,
            'club' => $this->club,
            'number' => 2,
        ]);

        $this->client->request('GET', sprintf('/club-admin/muster/teams/%s/edit', $team->id));
        $this->client->submitForm('Speichern', $this->leagueFields(1, [0, 1, 2]));

        self::assertResponseRedirects();
        self::assertSame(['Muster 1', 1], [refresh($team)->name, $team->number]);
    }

    #[Test]
    public function playerCanOnlyBeInOneTeamPerCompetition(): void
    {
        $existing = TeamFactory::createOne([
            'competition' => $this->league,
            'club' => $this->club,
            'number' => 1,
        ]);
        $existing->replacePlayers([$this->players[0]]);
        save($existing);

        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $this->client->submitForm('Speichern', $this->leagueFields(2, [0, 1, 2]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            1,
            substr_count(
                (string) $this->client->getResponse()->getContent(),
                needle: 'ist bereits in der Mannschaft Muster 1 gemeldet.',
            ),
            'The error is shown exactly once.',
        );
        self::assertSame(1, TeamFactory::repository()->count(['competition' => $this->league]));
    }

    #[Test]
    public function rejectsSamePlayerTwice(): void
    {
        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $this->client->submitForm('Speichern', $this->leagueFields(1, [0, 0, 1]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Ein Spieler kann nur einmal aufgeführt werden.');
    }

    #[Test]
    public function cupTeamNeedsTwoPlayersAndNoVenueOrCaptain(): void
    {
        $crawler = $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->cup->id));
        self::assertCount(2, $crawler->filter('select[name^="team[player"]'));
        self::assertSelectorNotExists('select[name="team[venue]"]');
        self::assertSelectorNotExists('select[name="team[captain]"]');

        $this->client->submitForm('Speichern', [
            'team[number]' => '1',
            'team[player1]' => $this->players[0]->id->toRfc4122(),
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Bitte einen Spieler wählen.');

        $this->client->submitForm('Speichern', [
            'team[number]' => '1',
            'team[player1]' => $this->players[0]->id->toRfc4122(),
            'team[player2]' => $this->players[1]->id->toRfc4122(),
        ]);
        self::assertResponseRedirects();
        $team = $this->team(1, $this->cup);
        self::assertNull($team->captain);

        // Editing the cup team works without a captain.
        $this->client->request('GET', sprintf('/club-admin/muster/teams/%s/edit', $team->id));
        $this->client->submitForm('Speichern', [
            'team[number]' => '1',
            'team[player1]' => $this->players[1]->id->toRfc4122(),
            'team[player2]' => $this->players[2]->id->toRfc4122(),
        ]);
        self::assertResponseRedirects();
        self::assertSame($this->ids([1, 2]), self::playerIds(refresh($team)));
    }

    #[Test]
    public function asksForVenueFirst(): void
    {
        $this->venue->activate(false);
        save($this->venue);

        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));

        self::assertSelectorTextContains('[role="alert"]', 'braucht der Verein ein Spiellokal');
    }

    #[Test]
    public function teamsOfOtherClubsAreNotFound(): void
    {
        $other = TeamFactory::createOne(['competition' => $this->league]);

        $this->client->request('GET', sprintf('/club-admin/muster/teams/%s/edit', $other->id));

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function teamsAreFixedAfterTheRegularDeadlineWhilePlayersMayStillBeRegistered(): void
    {
        $team = TeamFactory::createOne(['competition' => $this->league, 'club' => $this->club]);
        // Today is 15 July: past the regular deadline, before the late one (Nachmeldungen).
        $this->league->season->changeRegistrationDeadlines(
            new \DateTimeImmutable('2027-07-10'),
            new \DateTimeImmutable('2028-01-31'),
        );
        save($this->league->season);

        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', sprintf('/club-admin/muster/teams/%s/edit', $team->id));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/club-admin/muster/teams');
        self::assertSelectorTextContains(
            '.deadline-info',
            'Der Meldeschluss für Mannschaften (10.07.2027) ist vorbei.',
        );
        self::assertSelectorNotExists('main a[href$="/edit"]');
        self::assertSelectorNotExists('main a[href*="/teams/new/"]');

        $this->client->request('GET', '/club-admin/muster/players/new');
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function teamIsFixedOnceTheTkAssignedIt(): void
    {
        $open = TeamFactory::createOne(['competition' => $this->cup, 'club' => $this->club]);
        $assigned = TeamFactory::createOne([
            'competition' => $this->league,
            'club' => $this->club,
        ]);
        $assigned->assignTo(CategoryFactory::createOne(['competition' => $this->league]), null);
        save($assigned);

        $this->client->request('GET', '/club-admin/muster/teams');
        self::assertSelectorTextContains('.deadline-info', 'Bis dahin kannst du Mannschaften anmelden und ändern.');
        self::assertSelectorTextContains(
            '.deadline-info',
            'Sobald die TK eine Mannschaft einer Kategorie oder Gruppe zugeteilt hat',
        );
        self::assertSelectorExists(sprintf('main a[href="/club-admin/muster/teams/%s/edit"]', $open->id));
        self::assertSelectorNotExists(sprintf('main a[href="/club-admin/muster/teams/%s/edit"]', $assigned->id));

        $this->client->request('GET', sprintf('/club-admin/muster/teams/%s/edit', $assigned->id));
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', sprintf('/club-admin/muster/teams/%s/edit', $assigned->id));
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function tkChangesTheRegularPlayersOfAnAssignedTeam(): void
    {
        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $this->client->submitForm('Speichern', $this->leagueFields(1, [0, 1, 2]));
        $team = $this->team(1);
        $team->assignTo(CategoryFactory::createOne(['competition' => $this->league]), null);
        save($team);

        // Two players stay, one is replaced.
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', sprintf('/club-admin/muster/teams/%s/edit', $team->id));
        $this->client->submitForm('Speichern', $this->leagueFields(1, [2, 3, 0]));

        self::assertResponseRedirects();
        self::assertSame($this->ids([2, 3, 0]), self::playerIds(refresh($team)));
    }

    /**
     * @return list<string>
     */
    private static function captainChoices(Crawler $crawler): array
    {
        return array_values(
            $crawler
                ->filter('select[name="team[captain]"] option')
                ->each(static fn(Crawler $option): string => (string) $option->attr('value')),
        );
    }

    /**
     * @param list<int> $players indexes into $this->players
     *
     * @return array<string, string>
     */
    private function leagueFields(int $number, array $players): array
    {
        return [
            'team[number]' => (string) $number,
            'team[player1]' => $this->players[$players[0]]->id->toRfc4122(),
            'team[player2]' => $this->players[$players[1]]->id->toRfc4122(),
            'team[player3]' => $this->players[$players[2]]->id->toRfc4122(),
            'team[venue]' => $this->venue->id->toRfc4122(),
            'team[captain]' => $this->captain->id->toRfc4122(),
        ];
    }

    /**
     * @param list<int> $indexes
     *
     * @return list<string>
     */
    private function ids(array $indexes): array
    {
        return array_map(fn(int $index): string => $this->players[$index]->id->toRfc4122(), $indexes);
    }

    /**
     * @return list<string>
     */
    private static function playerIds(Team $team): array
    {
        return array_map(static fn(Player $player): string => $player->id->toRfc4122(), $team->players());
    }

    private function team(int $number, ?Competition $competition = null): Team
    {
        $team = TeamFactory::repository()->findOneBy([
            'competition' => $competition ?? $this->league,
            'club' => $this->club,
            'number' => $number,
        ]);
        self::assertInstanceOf(Team::class, $team);

        return $team;
    }
}
