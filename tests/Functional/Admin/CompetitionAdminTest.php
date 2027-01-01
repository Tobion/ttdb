<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Competition\CompetitionType;
use App\Domain\Match\MatchFormat;
use App\Domain\Standings\RuleSet;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

#[ResetDatabase]
final class CompetitionAdminTest extends WebTestCase
{
    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
    }

    #[Test]
    public function createsLeagueWithHalves(): void
    {
        SeasonFactory::new()->forYear(2027)->current()->create();

        $this->client->request('GET', '/admin/competition/new');
        self::assertInputValueSame('competition[name]', 'Mannschaftsmeisterschaft');
        $this->client->submitForm('Speichern', [
            'competition[firstHalfFrom]' => '2027-08-16',
            'competition[firstHalfTo]' => '2027-12-18',
            'competition[secondHalfFrom]' => '2028-01-10',
            'competition[secondHalfTo]' => '2028-05-20',
        ]);

        self::assertResponseRedirects();
        $competition = CompetitionFactory::repository()->findOneBy([]);
        self::assertInstanceOf(Competition::class, $competition);
        self::assertSame(CompetitionType::League, $competition->type);
        self::assertSame(MatchFormat::League3v3, $competition->format);
        self::assertSame('2028-01-10', $competition->secondHalfFrom?->format('Y-m-d'));
        self::assertSame('Meisterschaft', $competition->shortName, 'prefilled');
    }

    #[Test]
    public function aSecondLeagueGetsATeamPrefix(): void
    {
        $season = SeasonFactory::createOne();
        $seniors = CompetitionFactory::createOne(['season' => $season, 'name' => 'Seniorenmeisterschaft']);
        $team = TeamFactory::createOne([
            'competition' => $seniors,
            'club' => ClubFactory::createOne(['shortName' => 'Muster']),
            'number' => 1,
        ]);
        self::assertSame('Muster 1', $team->name);

        $this->client->request('GET', sprintf('/admin/competition/%s/edit', $seniors->id));
        $this->client->submitForm('Speichern', ['competition[teamPrefix]' => 's']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Der Zusatz besteht aus 1–5 Grossbuchstaben');

        $this->client->submitForm('Speichern', ['competition[teamPrefix]' => 'S', 'competition[shortName]' => ' ']);
        self::assertResponseStatusCodeSame(422, 'a short name is required');

        $this->client->submitForm('Speichern', [
            'competition[teamPrefix]' => 'S',
            'competition[shortName]' => 'Senioren',
        ]);
        self::assertResponseRedirects();
        self::assertSame('Muster S1', refresh($team)->name, 'the team names follow');
        self::assertSame('Senioren', refresh($seniors)->shortName);
    }

    #[Test]
    public function rejectsOverlappingHalves(): void
    {
        SeasonFactory::new()->current()->create();

        $this->client->request('GET', '/admin/competition/new');
        $this->client->submitForm('Speichern', [
            'competition[firstHalfFrom]' => '2027-08-16',
            'competition[firstHalfTo]' => '2028-02-01',
            'competition[secondHalfFrom]' => '2028-01-10',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Vorrunde und Rückrunde müssen aufeinanderfolgende Zeiträume sein.');
    }

    #[Test]
    public function createsCategoryAndGroupWithSttRules(): void
    {
        $league = CompetitionFactory::createOne();

        $this->client->request('GET', '/admin/category/new');
        $this->client->submitForm('Speichern', [
            'category[competition]' => $league->id->toRfc4122(),
            'category[name]' => ' Kategorie A ',
            'category[sort]' => '1',
        ]);
        self::assertResponseRedirects();
        $category = CategoryFactory::repository()->findOneBy(['name' => 'Kategorie A']);
        self::assertNotNull($category, 'The name is trimmed.');

        $this->client->request('GET', '/admin/match-group/new');
        $this->client->submitForm('Speichern', [
            'match_group[category]' => $category->id->toRfc4122(),
            'match_group[name]' => 'Gruppe A1',
            'match_group[ruleSet]' => 'stt',
            'match_group[promotionPlaces]' => '2',
            'match_group[relegationPlaces]' => '1',
        ]);
        self::assertResponseRedirects();
        $group = MatchGroupFactory::repository()->findOneBy(['name' => 'Gruppe A1']);
        self::assertInstanceOf(MatchGroup::class, $group);
        self::assertSame(RuleSet::Stt, $group->ruleSet);
        self::assertSame([2, 1], [$group->promotionPlaces, $group->relegationPlaces]);
    }

    #[Test]
    public function assignsLeagueTeamToGroup(): void
    {
        $league = CompetitionFactory::createOne();
        $categoryA = CategoryFactory::createOne(['competition' => $league, 'name' => 'Kategorie A', 'sort' => 1]);
        $categoryB = CategoryFactory::createOne(['competition' => $league, 'name' => 'Kategorie B', 'sort' => 2]);
        $groupA1 = MatchGroupFactory::createOne(['category' => $categoryA, 'name' => 'Gruppe A1']);
        $groupB1 = MatchGroupFactory::createOne(['category' => $categoryB, 'name' => 'Gruppe B1']);
        $team = TeamFactory::createOne(['competition' => $league]);

        $this->client->request('GET', sprintf('/admin/team/%s/edit', $team->id));
        $this->client->submitForm('Speichern', [
            'team_assignment[category]' => $categoryA->id->toRfc4122(),
            'team_assignment[group]' => $groupB1->id->toRfc4122(),
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Die Gruppe gehört nicht zur gewählten Kategorie.');

        $this->client->submitForm('Speichern', [
            'team_assignment[category]' => $categoryA->id->toRfc4122(),
            'team_assignment[group]' => $groupA1->id->toRfc4122(),
        ]);
        self::assertResponseRedirects();
        self::assertSame('Gruppe A1', refresh($team)->group?->name);
    }

    #[Test]
    public function cupTeamsGetSeedInsteadOfGroup(): void
    {
        $cup = CompetitionFactory::new()->cup()->create();
        $category = CategoryFactory::createOne(['competition' => $cup, 'name' => 'Kategorie B']);
        $team = TeamFactory::createOne(['competition' => $cup]);

        $this->client->request('GET', sprintf('/admin/team/%s/edit', $team->id));
        self::assertSelectorNotExists('select[name="team_assignment[group]"]');
        $this->client->submitForm('Speichern', [
            'team_assignment[category]' => $category->id->toRfc4122(),
            'team_assignment[seed]' => '3',
        ]);

        self::assertResponseRedirects();
        $team = refresh($team);
        self::assertSame(3, $team->seed);
        self::assertSame('Kategorie B', $team->category?->name);
    }

    #[Test]
    public function groupsAreFilteredByCompetition(): void
    {
        $old = CompetitionFactory::createOne(['season' => SeasonFactory::new()->forYear(2026)]);
        $new = CompetitionFactory::createOne(['season' => SeasonFactory::new()->forYear(2027)]);
        $cup = CompetitionFactory::new()->cup()->create(['season' => $new->season]);
        MatchGroupFactory::createOne([
            'category' => CategoryFactory::new(['competition' => $old, 'name' => 'Kategorie A']),
            'name' => 'Alt A1',
        ]);
        MatchGroupFactory::createOne([
            'category' => CategoryFactory::new(['competition' => $new, 'name' => 'Kategorie A']),
            'name' => 'Neu A1',
        ]);

        $this->client->request('GET', sprintf(
            '/admin/match-group?filters[competition][comparison]==&filters[competition][value]=%s',
            $new->id->toRfc4122(),
        ));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Neu A1');
        self::assertSelectorTextNotContains('table', 'Alt A1');

        $this->client->request('GET', sprintf(
            '/admin/match-group?filters[competition][comparison]=!=&filters[competition][value]=%s',
            $new->id->toRfc4122(),
        ));
        self::assertSelectorTextContains('table', 'Alt A1');
        self::assertSelectorTextNotContains('table', 'Neu A1');

        // Only leagues have groups
        $this->client->request('GET', '/admin/match-group/render-filters');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists(sprintf('select[name="filters[competition][value]"] option[value="%s"]', $new->id));
        self::assertSelectorNotExists(sprintf(
            'select[name="filters[competition][value]"] option[value="%s"]',
            $cup->id,
        ));
    }
}
