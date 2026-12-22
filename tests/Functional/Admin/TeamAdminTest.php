<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Club;
use App\Entity\Team;
use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\save;

/**
 * The team list starts with the teams the TK still has to assign (new registrations of the clubs).
 */
#[ResetDatabase]
final class TeamAdminTest extends WebTestCase
{
    use NoMissingTranslationsTrait;

    #[Test]
    public function teamsStillToBeAssignedAreListedFirst(): void
    {
        $client = static::createClient();
        $client->loginUser(AppUserFactory::new()->tk()->create());
        $season = SeasonFactory::new()->forYear(2027)->current()->create();
        $league = CompetitionFactory::createOne(['season' => $season]);
        $cup = CompetitionFactory::new()->cup()->create(['season' => $season]);
        $category = CategoryFactory::createOne(['competition' => $league, 'name' => 'Kategorie A']);
        $group = MatchGroupFactory::createOne(['category' => $category, 'name' => 'Gruppe A1']);
        $cupCategory = CategoryFactory::createOne(['competition' => $cup, 'name' => 'Kategorie A']);
        $club = ClubFactory::createOne(['shortName' => 'Muster', 'slug' => 'muster']);

        $assigned = self::team($club, ['competition' => $league, 'number' => 1]);
        $assigned->assignTo($category, $group);
        save($assigned);
        // League team with category but without group: still to be assigned.
        $withoutGroup = self::team($club, ['competition' => $league, 'number' => 2]);
        $withoutGroup->assignTo($category, null);
        save($withoutGroup);
        $withdrawn = self::team($club, ['competition' => $league, 'number' => 3]);
        $withdrawn->withdraw(new \DateTimeImmutable('2027-09-01'));
        save($withdrawn);
        $newCupTeam = self::team($club, ['competition' => $cup, 'number' => 1]);
        $assignedCupTeam = self::team($club, ['competition' => $cup, 'number' => 2]);
        $assignedCupTeam->assignTo($cupCategory, null);
        $anna = PlayerFactory::createOne(['person' => PersonFactory::new([
            'firstName' => 'Anna',
            'lastName' => 'Muster',
        ])]);
        $assignedCupTeam->replacePlayers([$anna]);
        $newCupTeam->replacePlayers([$anna]);
        save($assignedCupTeam);
        save($newCupTeam);

        $client->enableProfiler();
        $crawler = $client->request('GET', '/admin/team');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($client);
        self::assertSelectorTextContains('body', 'Nicht zugeteilt: 2 Mannschaften');
        self::assertEqualsCanonicalizing(
            [$withoutGroup->id->toRfc4122(), $newCupTeam->id->toRfc4122()],
            $crawler
                ->filter('tr[data-unassigned-team]')
                ->each(static fn($row): string => (string) $row->attr('data-unassigned-team')),
        );
        self::assertSelectorExists(sprintf('a[href$="/admin/team/%s/edit"]', $newCupTeam->id->toRfc4122()));
        // Players as "first name last name" in both lists.
        self::assertSelectorTextContains(sprintf('tr[data-unassigned-team="%s"]', $newCupTeam->id), 'Anna Muster');
        self::assertSelectorTextContains(sprintf('tr[data-id="%s"]', $assignedCupTeam->id), 'Anna Muster');
        // The other list: assigned and withdrawn teams (a withdrawn team needs no assignment).
        self::assertEqualsCanonicalizing(
            [$assigned->id->toRfc4122(), $withdrawn->id->toRfc4122(), $assignedCupTeam->id->toRfc4122()],
            $crawler->filter('tr[data-id]')->each(static fn($row): string => (string) $row->attr('data-id')),
        );
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function team(Club $club, array $attributes): Team
    {
        return TeamFactory::new(['club' => $club])->create($attributes);
    }

    #[Test]
    public function withEverythingAssignedThereIsOneList(): void
    {
        $client = static::createClient();
        $client->loginUser(AppUserFactory::new()->tk()->create());

        $client->request('GET', '/admin/team');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('tr[data-unassigned-team]');
        self::assertSelectorTextNotContains('body', 'Nicht zugeteilt');
    }

    #[Test]
    public function theTkChangesVenueAndCaptainOfALeagueTeam(): void
    {
        $client = static::createClient();
        $client->loginUser(AppUserFactory::new()->tk()->create());
        $club = ClubFactory::createOne(['shortName' => 'Muster', 'slug' => 'muster']);
        $oldVenue = VenueFactory::createOne(['club' => $club, 'name' => 'Alte Halle']);
        $newVenue = VenueFactory::createOne(['club' => $club, 'name' => 'Neue Halle']);
        $inactiveVenue = VenueFactory::createOne(['club' => $club, 'name' => 'Geschlossene Halle']);
        $inactiveVenue->activate(false);
        save($inactiveVenue);
        VenueFactory::createOne(['name' => 'Fremde Halle']);
        $oldCaptain = PersonFactory::createOne(['firstName' => 'Otto', 'lastName' => 'Alt']);
        $newCaptain = PersonFactory::createOne(['firstName' => 'Nina', 'lastName' => 'Neu']);
        $team = self::team($club, ['number' => 1]);
        $team->changeContact($oldCaptain, $oldVenue);
        save($team);

        $client->enableProfiler();
        $crawler = $client->request('GET', sprintf('/admin/team/%s/edit', $team->id->toRfc4122()));

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($client);
        $venues = $crawler
            ->filter('select[name="team_assignment[venue]"] option')
            ->each(static fn($option): string => $option->text());
        self::assertSame(['– kein Spiellokal –', 'Alte Halle', 'Neue Halle'], $venues);

        $client->submitForm('Speichern', [
            'team_assignment[venue]' => $newVenue->id->toRfc4122(),
            'team_assignment[captain]' => $newCaptain->id->toRfc4122(),
        ]);

        self::assertResponseRedirects();
        $team = refresh($team);
        self::assertSame($newVenue->id->toRfc4122(), $team->venue?->id->toRfc4122());
        self::assertSame($newCaptain->id->toRfc4122(), $team->captain?->id->toRfc4122());
    }

    #[Test]
    public function cupTeamsHaveNeitherVenueNorCaptain(): void
    {
        $client = static::createClient();
        $client->loginUser(AppUserFactory::new()->tk()->create());
        $team = TeamFactory::createOne(['competition' => CompetitionFactory::new()->cup()]);

        $client->request('GET', sprintf('/admin/team/%s/edit', $team->id->toRfc4122()));

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('select[name="team_assignment[venue]"]');
        self::assertSelectorNotExists('select[name="team_assignment[captain]"]');
    }
}
