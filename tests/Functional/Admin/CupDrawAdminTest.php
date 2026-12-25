<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\CupRound;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Tests\Support\CupFixture;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;
use function Zenstruck\Foundry\Persistence\save;

#[ResetDatabase]
final class CupDrawAdminTest extends WebTestCase
{
    use NoMissingTranslationsTrait;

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
    public function tkSetsMovesAndRemovesTheDeadlinesOfTheRounds(): void
    {
        $this->client->request('GET', $this->url());
        self::assertSelectorNotExists('form[name="cup_round_deadlines"]', 'no rounds without a bracket');
        $this->client->submitForm('Tableau erstellen');
        $this->client->enableProfiler();
        $this->client->followRedirect();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('form[name="cup_round_deadlines"]', 'Viertelfinal');
        $this->saveDeadlines('2027-10-29', '2027-12-17');
        self::assertResponseRedirects();
        self::assertSame(['2027-10-29', '2027-12-17', null], $this->deadlines());

        // Public with the bracket; still changed after the publication
        $this->client->followRedirect();
        $this->client->submitForm('Veröffentlichen');
        $this->client->request('GET', '/cup/' . $this->fixture->cup->id->toRfc4122());
        self::assertSelectorTextSame('.bracket-round:nth-child(1) .bracket-deadline', 'bis Fr. 29.10.2027');
        self::assertSelectorCount(3, '.bracket-deadline', 'a line in every round keeps the columns aligned');
        $this->client->request('GET', $this->url());
        $this->saveDeadlines('2027-11-05', '');
        self::assertSame(['2027-11-05', null, null], $this->deadlines());
    }

    #[Test]
    public function deadlinesFollowTheRoundsAndLieInTheSeason(): void
    {
        $this->client->request('GET', $this->url());
        $this->client->submitForm('Tableau erstellen');
        $this->client->followRedirect();

        $this->saveDeadlines('2027-12-17', '2027-10-29');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Das Datum liegt vor dem einer früheren Runde.');
        $this->saveDeadlines('2029-10-29', '');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Das Datum muss innerhalb der Saison liegen.');
        self::assertSame([null, null, null], $this->deadlines());
    }

    #[Test]
    public function aSmallerBracketDropsTheDeadlinesOfRoundsItNoLongerHas(): void
    {
        $category = $this->fixture->category;
        $this->client->request('GET', $this->url());
        $this->client->submitForm('Tableau erstellen');
        $category = refresh($category);

        foreach ([1 => '2027-10-29', 2 => '2027-12-17', 3 => '2028-02-25'] as $round => $date) {
            $category->changeRoundDeadline($round, new \DateTimeImmutable($date));
        }

        save($category);
        // 4 teams instead of 5: two rounds instead of three
        $team = refresh($this->fixture->teams[2]);
        $team->withdraw(new \DateTimeImmutable('2027-09-01'));
        save($team);
        $this->client->request('GET', $this->url());
        $this->client->submitForm('Tableau erstellen');

        self::assertSame(['2027-10-29', '2027-12-17', null], $this->deadlines());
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

    private function saveDeadlines(string $first, string $second): void
    {
        $this->client->submitForm('Daten speichern', [
            'cup_round_deadlines[round_1]' => $first,
            'cup_round_deadlines[round_2]' => $second,
        ]);
    }

    /**
     * @return list<?string> of rounds 1 to 3
     */
    private function deadlines(): array
    {
        $dates = [];

        foreach (repository(CupRound::class)->findBy(['category' => $this->fixture->category->id]) as $round) {
            $dates[$round->number] = refresh($round)->playBy->format('Y-m-d');
        }

        return [$dates[1] ?? null, $dates[2] ?? null, $dates[3] ?? null];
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
