<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Tests\Support\CupFixture;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

final class CupDrawAdminTest extends WebTestCase
{
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

    private KernelBrowser $client;
    private CupFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        // Team1 … Team5: seeds by points 3, 1, 5, 2, 4
        $this->fixture = new CupFixture([12, 20, 4, 15, 10]);
    }

    #[Test]
    public function tkSeedsBuildsSwapsAndPublishes(): void
    {
        $this->client->request('GET', '/admin/category');
        self::assertSelectorExists(sprintf('a.action-cupDraw[href$="%s"]', $this->url()));

        $this->client->enableProfiler();
        $this->client->request('GET', $this->url());
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('body', 'Noch kein Tableau erstellt.');

        $this->client->submitForm('Nach Klassierung setzen');
        $this->client->followRedirect();
        self::assertSame(1, refresh($this->fixture->teams[1])->seed);
        self::assertInputValueSame($this->seedField(1), '1');

        // The TK swaps seeds 4 and 5 by hand and builds the bracket
        $this->client->submitForm('Tableau erstellen', [$this->seedField(4) => '5', $this->seedField(2) => '4']);
        $this->client->followRedirect();
        self::assertSame(4, repository(TeamMatch::class)->count(['category' => $this->fixture->category]), '1 + 2 + 1');
        self::assertSelectorTextContains('body', 'Tableau (Entwurf)');
        self::assertSelectorCount(3, '.bracket-bye');

        // 5 teams: the only first-round match is seed 4 (Team3) against 5 (Team5), the weaker at home
        $match = repository(TeamMatch::class)->findOneBy(['category' => $this->fixture->category, 'cupRound' => 1]);
        self::assertInstanceOf(TeamMatch::class, $match);
        self::assertSame(['Team5 1', 'Team3 1'], [$match->homeTeam?->name, $match->awayTeam?->name]);

        $this->client->submitForm('Heim/Gast tauschen');
        $this->client->followRedirect();
        self::assertSame('Team3 1', refresh($match)->homeTeam?->name);

        $this->client->submitForm('Veröffentlichen');
        $this->client->followRedirect();
        self::assertTrue(refresh($this->fixture->category)->isBracketPublished());
        self::assertSelectorTextContains('body', 'Veröffentlicht am');
        self::assertSelectorNotExists('button:contains("Tableau erstellen")');
        self::assertSelectorNotExists('button:contains("Heim/Gast tauschen")');
    }

    #[Test]
    public function notesAreEditedWithTheCompetition(): void
    {
        $this->client->request('GET', sprintf('/admin/competition/%s/edit', $this->fixture->cup->id->toRfc4122()));
        $this->client->submitForm('Speichern', ['competition[notes]' => 'Final am 15. Mai.']);

        self::assertResponseRedirects();
        self::assertSame('Final am 15. Mai.', refresh($this->fixture->cup)->notes);
    }

    #[Test]
    public function leagueCategoriesHaveNoDraw(): void
    {
        $league = CategoryFactory::createOne();

        $this->client->request('GET', sprintf('/admin/category/%s/cup-draw', $league->id->toRfc4122()));

        self::assertResponseStatusCodeSame(404);
    }

    private function url(): string
    {
        return sprintf('/admin/category/%s/cup-draw', $this->fixture->category->id->toRfc4122());
    }

    private function seedField(int $team): string
    {
        return sprintf('cup_draw[%s]', $this->fixture->teams[$team]->id->toRfc4122());
    }
}
