<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\Season;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The season switcher in the breadcrumb leads to the same kind of page in another season, and the navigation
 * follows the season of the page.
 */
final class SeasonSwitchTest extends WebTestCase
{
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

    private KernelBrowser $client;
    private Season $old;
    private Season $current;
    private Competition $oldLeague;
    private Competition $currentLeague;
    private Competition $oldTournament;
    private Category $category;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->old = SeasonFactory::new()->forYear(2025)->create();
        $this->current = SeasonFactory::new()->forYear(2026)->current()->create();
        $this->oldLeague = CompetitionFactory::createOne(['season' => $this->old]);
        $this->currentLeague = CompetitionFactory::createOne(['season' => $this->current]);
        // Only the old season has a cup and a tournament.
        CompetitionFactory::new()->cup()->create(['season' => $this->old]);
        $this->oldTournament = CompetitionFactory::new()->tournament()->create(['season' => $this->old]);
        $this->category = CategoryFactory::createOne(['competition' => $this->oldTournament, 'name' => 'Kategorie 1']);
        $club = ClubFactory::createOne();
        TeamFactory::createOne([
            'competition' => $this->oldLeague,
            'club' => $club,
            'number' => 1,
        ]);
        TeamFactory::createOne([
            'competition' => $this->currentLeague,
            'club' => $club,
            'number' => 1,
        ]);
    }

    #[Test]
    public function aPageOfAnOldSeasonOffersTheOtherSeasonsAndTheNavigationFollowsIt(): void
    {
        $this->client->enableProfiler();
        $this->client->request('GET', '/league/' . $this->oldLeague->id->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('.season-notice', 'Saison 2025/26 (abgeschlossen).');
        self::assertSelectorExists('.season-notice a[href="/season/zh-2026-27"]');
        self::assertSelectorTextContains('.season-notice a', 'Zur aktuellen Saison 2026/27');
        // Newest first; each leads to the league of that season.
        self::assertSelectorTextSame('.season-switch li:first-child a', '2026/27');
        self::assertSelectorExists('.season-switch a[href="/season/zh-2026-27/go/league"]');
        self::assertSelectorExists('.season-switch a[href="/season/zh-2025-26/go/league"][aria-current]');
        // The navigation shows the old season's competitions, the cup and RLT included.
        self::assertSelectorExists(sprintf('.site-nav a[href="/league/%s"]', $this->oldLeague->id->toRfc4122()));
        self::assertSelectorExists(sprintf(
            '.site-nav a[href="/tournament/%s"]',
            $this->oldTournament->id->toRfc4122(),
        ));

        $this->client->request('GET', '/league/' . $this->currentLeague->id->toRfc4122());
        self::assertSelectorNotExists('.season-notice');
        self::assertSelectorNotExists(sprintf(
            '.site-nav a[href="/tournament/%s"]',
            $this->oldTournament->id->toRfc4122(),
        ));
    }

    #[Test]
    public function theTeamPageSwitchesToTheSameTeam(): void
    {
        $old = $this->teamOf($this->oldLeague);
        $this->client->request('GET', '/team/' . $old);

        self::assertSelectorExists(sprintf('.season-switch a[href="/season/zh-2026-27/go/league?team=%s"]', $old));

        $this->client->request('GET', '/season/zh-2026-27/go/league?team=' . $old);
        self::assertResponseRedirects('/team/' . $this->teamOf($this->currentLeague));
    }

    #[Test]
    public function aSeniorsTeamSwitchesToTheSeniorsTeam(): void
    {
        // A second league with team prefix "S" in both seasons: "Muster S1" is another team than "Muster 1".
        $club = TeamFactory::repository()->findOneBy(['competition' => $this->oldLeague])?->club;
        $oldSeniors = CompetitionFactory::createOne(['season' => $this->old, 'name' => 'Senioren']);
        $oldSeniors->changeTeamPrefix('S');
        $currentSeniors = CompetitionFactory::createOne(['season' => $this->current, 'name' => 'Senioren']);
        $currentSeniors->changeTeamPrefix('S');
        $old = TeamFactory::createOne(['competition' => $oldSeniors, 'club' => $club, 'number' => 1]);
        $current = TeamFactory::createOne(['competition' => $currentSeniors, 'club' => $club, 'number' => 1]);

        $this->client->request('GET', '/team/' . $old->id->toRfc4122());
        self::assertSelectorTextContains('h1', 'S1');

        $this->client->request('GET', '/season/zh-2026-27/go/league?team=' . $old->id->toRfc4122());
        self::assertResponseRedirects('/team/' . $current->id->toRfc4122());
    }

    #[Test]
    public function theSwitchFallsBackToWhatTheSeasonHas(): void
    {
        $oldLeague = '/league/' . $this->oldLeague->id->toRfc4122();
        $currentLeague = '/league/' . $this->currentLeague->id->toRfc4122();

        $this->client->request('GET', '/season/zh-2025-26/go/league?team=gone-1');
        self::assertResponseRedirects($oldLeague, message: 'team missing: the league');

        $this->client->request('GET', '/season/zh-2026-27/go/cup');
        self::assertResponseRedirects('/season/zh-2026-27', message: 'no cup: the season overview');

        $this->client->request('GET', '/season/zh-2026-27/go/tournament?category=Kategorie%201');
        self::assertResponseRedirects('/season/zh-2026-27', message: 'no tournament: the season overview');

        $this->client->request('GET', '/season/zh-2025-26/go/tournament?category=Kategorie%201');
        self::assertResponseRedirects(sprintf(
            '/tournament/%s/category/%s',
            $this->oldTournament->id->toRfc4122(),
            $this->category->id->toRfc4122(),
        ));

        $this->client->request('GET', '/season/zh-2026-27/go/schedule');
        self::assertResponseRedirects('/season/zh-2026-27/schedule');

        $this->client->request('GET', '/season/zh-2026-27/go/league');
        self::assertResponseRedirects($currentLeague);

        $this->client->request('GET', '/season/zh-2026-27/go/nonsense');
        self::assertResponseStatusCodeSame(404);
    }

    private function teamOf(Competition $league): string
    {
        $team = TeamFactory::repository()->findOneBy(['competition' => $league, 'number' => 1]);
        self::assertNotNull($team);

        return $team->id->toRfc4122();
    }
}
