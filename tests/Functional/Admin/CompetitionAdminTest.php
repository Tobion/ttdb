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
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

final class CompetitionAdminTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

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
            'category[code]' => 'a',
            'category[name]' => 'Kategorie A',
            'category[sort]' => '1',
        ]);
        self::assertResponseRedirects();
        $category = CategoryFactory::repository()->findOneBy(['code' => 'A']);
        self::assertNotNull($category, 'The code is upper-cased.');

        $this->client->request('GET', '/admin/match-group/new');
        $this->client->submitForm('Speichern', [
            'match_group[category]' => $category->id->toRfc4122(),
            'match_group[code]' => 'A1',
            'match_group[ruleSet]' => 'stt',
        ]);
        self::assertResponseRedirects();
        $group = MatchGroupFactory::repository()->findOneBy(['code' => 'A1']);
        self::assertInstanceOf(MatchGroup::class, $group);
        self::assertSame(RuleSet::Stt, $group->ruleSet);
    }

    #[Test]
    public function assignsLeagueTeamToGroup(): void
    {
        $league = CompetitionFactory::createOne();
        $categoryA = CategoryFactory::createOne(['competition' => $league, 'code' => 'A', 'sort' => 1]);
        $categoryB = CategoryFactory::createOne(['competition' => $league, 'code' => 'B', 'sort' => 2]);
        $groupA1 = MatchGroupFactory::createOne(['category' => $categoryA, 'code' => 'A1']);
        $groupB1 = MatchGroupFactory::createOne(['category' => $categoryB, 'code' => 'B1']);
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
        self::assertSame('A1', refresh($team)->group?->code);
    }

    #[Test]
    public function cupTeamsGetSeedInsteadOfGroup(): void
    {
        $cup = CompetitionFactory::new()->cup()->create();
        $category = CategoryFactory::createOne(['competition' => $cup, 'code' => 'B']);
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
        self::assertSame('B', $team->category?->code);
    }
}
