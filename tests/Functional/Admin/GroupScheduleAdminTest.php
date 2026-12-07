<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Venue\Weekday;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Tests\Support\LeagueGroupFixture;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

final class GroupScheduleAdminTest extends WebTestCase
{
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

    private KernelBrowser $client;
    private LeagueGroupFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->fixture = new LeagueGroupFixture([
            'muster-1' => ['Muster', 30, Weekday::Tuesday],
            'muster-2' => ['Muster', 20, Weekday::Tuesday],
            'basel-1' => ['Basel', 25, Weekday::Wednesday],
            'chur-1' => ['Chur', 10, Weekday::Thursday],
            'zug-1' => ['Zug', 15, Weekday::Monday],
        ]);
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
    }

    #[Test]
    public function tkGeneratesReviewsAndPublishesTheSchedule(): void
    {
        $this->client->request('GET', '/admin/match-group');
        self::assertSelectorExists(sprintf('a.action-schedule[href$="%s"]', $this->url()));

        $this->client->enableProfiler();
        $this->client->request('GET', $this->url());
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('body', 'Noch keine Spiele.');

        $this->client->submitForm('Nach Klassierung setzen');
        $this->client->followRedirect();
        self::assertSame(1, refresh($this->fixture->teams['muster-1'])->seed);

        $this->client->submitForm('Spielplan generieren');
        $this->client->enableProfiler();
        $this->client->followRedirect();
        self::assertNoMissingTranslations($this->client);
        // 5 teams: 5 rounds per half with a bye each, 2 matches per round
        self::assertCount(20, $this->groupMatches());
        self::assertSelectorTextContains('body', 'Spielplan (Entwurf)');
        self::assertSelectorTextContains('body', '1. Runde · Vorrunde');
        self::assertSelectorTextContains('body', '10. Runde · Rückrunde');

        // Not public yet
        $this->client->request('GET', '/group/' . $this->fixture->group->id->toRfc4122());
        self::assertSelectorTextContains('main', 'Keine Spiele.');

        $match = $this->groupMatches()[0];
        $home = $match->homeTeam?->slug;
        $this->client->request('GET', $this->url());
        $this->client->submit($this->client->getCrawler()->filter(sprintf('#match-%s form', $match->id))->form());
        self::assertResponseRedirects();
        self::assertNotSame($home, refresh($match)->homeTeam?->slug, 'home and away swapped');

        $this->client->request('GET', $this->url());
        $this->client->submitForm('Veröffentlichen');
        $this->client->followRedirect();
        self::assertTrue(refresh($this->fixture->group)->isSchedulePublished());
        self::assertSelectorTextContains('body', 'Veröffentlicht am');
        self::assertSelectorNotExists('button:contains("Spielplan generieren")');
        self::assertSelectorNotExists('button:contains("Heim/Gast tauschen")');

        $this->client->request('GET', '/group/' . $this->fixture->group->id->toRfc4122());
        self::assertSelectorTextContains('main', 'Muster 1');
        self::assertSelectorTextNotContains('main', 'Keine Spiele.');
    }

    #[Test]
    public function generatingNeedsTheHalves(): void
    {
        $this->fixture->league->changeHalves(null, null, null, null);
        \Zenstruck\Foundry\Persistence\save($this->fixture->league);

        $this->client->request('GET', $this->url());
        $this->client->submitForm('Spielplan generieren');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains(
            'body',
            'Nicht möglich: Für die Meisterschaft sind noch keine Daten der Vor- und Rückrunde erfasst',
        );
    }

    private function url(): string
    {
        return sprintf('/admin/match-group/%s/schedule', $this->fixture->group->id->toRfc4122());
    }

    /**
     * @return list<TeamMatch>
     */
    private function groupMatches(): array
    {
        return repository(TeamMatch::class)->findBy(['group' => $this->fixture->group], ['scheduleRound' => 'ASC']);
    }
}
