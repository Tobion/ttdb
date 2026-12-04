<?php

declare(strict_types=1);

namespace App\Tests\Functional\ClubAdmin;

use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\Team;
use App\Entity\Venue;
use App\Factory\AppUserFactory;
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
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

final class TeamRegistrationTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;
    private Club $club;
    private Competition $league;
    private Competition $cup;
    private Venue $venue;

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

        foreach (range(start: 1, end: 4) as $i) {
            $this->players[] = PlayerRegistrationFactory::createOne([
                'club' => $this->club,
                'season' => $season,
            ])->player;
        }

        $this->client->loginUser(AppUserFactory::new()->adminOf($this->club)->create());
    }

    #[Test]
    public function registersLeagueTeamsWithRegularPlayers(): void
    {
        $captain = PersonFactory::createOne();

        $this->client->request('GET', '/club-admin/muster/teams');
        $this->client->clickLink('Mannschaftsmeisterschaft: Mannschaft anmelden');
        $this->client->submitForm('Speichern', [
            'team[player1]' => $this->players[2]->id->toRfc4122(),
            'team[player2]' => $this->players[0]->id->toRfc4122(),
            'team[player3]' => $this->players[1]->id->toRfc4122(),
            'team[venue]' => $this->venue->id->toRfc4122(),
            'team[captain]' => $captain->id->toRfc4122(),
        ]);

        self::assertResponseRedirects('/club-admin/muster/teams?season=2027-28');
        $team = $this->team('muster-1');
        self::assertSame('Muster 1', $team->name);
        self::assertSame(array_map(static fn(Player $player): string => $player->id->toRfc4122(), [
            $this->players[2],
            $this->players[0],
            $this->players[1],
        ]), array_map(static fn(Player $player): string => $player->id->toRfc4122(), $team->players()));
        self::assertTrue($team->captain?->id->equals($captain->id));
        self::assertTrue($team->venue?->id->equals($this->venue->id));

        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $this->client->submitForm('Speichern', ['team[player1]' => $this->players[3]->id->toRfc4122()]);
        self::assertResponseRedirects();
        self::assertSame(2, $this->team('muster-2')->number);
    }

    #[Test]
    public function playerCanOnlyBeInOneTeamPerCompetition(): void
    {
        $existing = TeamFactory::createOne([
            'competition' => $this->league,
            'club' => $this->club,
            'number' => 1,
            'slug' => 'muster-1',
        ]);
        $existing->replacePlayers([$this->players[0]]);
        save($existing);

        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $this->client->submitForm('Speichern', ['team[player1]' => $this->players[0]->id->toRfc4122()]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'ist bereits in der Mannschaft Muster 1 gemeldet.');
        self::assertSame(1, TeamFactory::repository()->count(['competition' => $this->league]));
    }

    #[Test]
    public function rejectsSamePlayerTwice(): void
    {
        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));
        $this->client->submitForm('Speichern', [
            'team[player1]' => $this->players[0]->id->toRfc4122(),
            'team[player2]' => $this->players[0]->id->toRfc4122(),
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Ein Spieler kann nur einmal aufgeführt werden.');
    }

    #[Test]
    public function cupTeamHasTwoPlayersAndNoVenue(): void
    {
        $crawler = $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->cup->id));

        self::assertCount(2, $crawler->filter('select[name^="team[player"]'));
        self::assertSelectorNotExists('select[name="team[venue]"]');
    }

    #[Test]
    public function teamsOfOtherClubsAreNotFound(): void
    {
        $other = TeamFactory::createOne(['competition' => $this->league]);

        $this->client->request('GET', sprintf('/club-admin/muster/teams/%s/edit', $other->id));

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function registrationClosesWithTheSeasonDeadline(): void
    {
        $this->league->season->changeRegistrationDeadlines(null, new \DateTimeImmutable('2027-07-01'));
        save($this->league->season);

        $this->client->request('GET', sprintf('/club-admin/muster/teams/new/%s', $this->league->id));

        self::assertResponseStatusCodeSame(403);
    }

    private function team(string $slug): Team
    {
        $team = TeamFactory::repository()->findOneBy(['competition' => $this->league, 'slug' => $slug]);
        self::assertInstanceOf(Team::class, $team);

        return $team;
    }
}
