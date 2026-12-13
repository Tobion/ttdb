<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\EloRange;
use App\Entity\RatingFreeze;
use App\Entity\Season;
use App\Factory\AppUserFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

final class SeasonAdminTest extends WebTestCase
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
    public function proposesNextSeasonAndCreatesIt(): void
    {
        SeasonFactory::new()->forYear(2027)->current()->create();

        $crawler = $this->client->request('GET', '/admin/season/new');
        self::assertInputValueSame('season[startYear]', '2028');
        self::assertSelectorTextContains('body', 'Danach meldet nur noch die TK an.');
        self::assertSelectorTextContains('body', 'Eine neue Saison wird nicht automatisch aktuell.');
        self::assertInputValueSame('season[startsOn]', '2028-08-01');
        $this->client->submit($crawler
            ->selectButton('Speichern')
            ->form([
                'season[substituteLimit]' => '2',
            ]));

        self::assertResponseRedirects();
        $season = SeasonFactory::repository()->findOneBy(['name' => '2028/29']);
        self::assertInstanceOf(Season::class, $season);
        self::assertSame('zh-2028-29', $season->slug);
        self::assertSame(2, $season->substituteLimit);
        self::assertSame('2029-01-31', $season->lateRegistrationDeadline?->format('Y-m-d'));
        self::assertFalse($season->current);
    }

    #[Test]
    public function rejectsExistingSeasonAndInvalidDates(): void
    {
        SeasonFactory::new()->forYear(2027)->create();

        $this->client->request('GET', '/admin/season/new');
        $this->client->submitForm('Speichern', [
            'season[startYear]' => '2027',
            'season[startsOn]' => '2027-08-01',
            'season[endsOn]' => '2027-07-01',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Diese Saison existiert in der Region bereits.');
        self::assertSelectorTextContains('body', 'Das Ende muss nach dem Beginn liegen.');
    }

    #[Test]
    public function editsSeasonButNotItsYear(): void
    {
        $season = SeasonFactory::new()->forYear(2027)->create();

        $this->client->request('GET', sprintf('/admin/season/%s/edit', $season->id));
        self::assertSelectorExists('input[name="season[startYear]"][disabled]');
        $this->client->submitForm('Speichern', ['season[substituteLimit]' => '4']);

        self::assertResponseRedirects();
        self::assertSame(4, refresh($season)->substituteLimit);
    }

    #[Test]
    public function makesSeasonCurrent(): void
    {
        $previous = SeasonFactory::new()->forYear(2026)->current()->create();
        $next = SeasonFactory::new()->forYear(2027)->create();

        $crawler = $this->client->request('GET', '/admin/season');
        self::assertSelectorTextContains(
            'body',
            'Die aktuelle Saison zeigt die öffentliche Website standardmässig an.',
        );
        $form = $crawler->filter(sprintf('form[action*="/admin/season/%s/make-current"]', $next->id))->form();
        $this->client->submit($form);
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', '2027/28 ist jetzt die aktuelle Saison.');
        self::assertTrue(refresh($next)->current);
        self::assertFalse(refresh($previous)->current);
    }

    #[Test]
    public function editsTheEloRangesOfASeason(): void
    {
        $season = SeasonFactory::new()->forYear(2027)->current()->create();

        $this->client->request('GET', sprintf('/admin/season/%s/elo-ranges', $season->id));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'keine eigene Tabelle');
        // prefilled with the STT table: C6 from 930, starting at 960
        self::assertInputValueSame('elo_ranges[rows][5][minElo]', '930');
        self::assertInputValueSame('elo_ranges[rows][5][startingElo]', '960');

        $this->client->submitForm('Speichern', ['elo_ranges[rows][5][minElo]' => '800']);
        self::assertResponseStatusCodeSame(422, 'below the minimum of C5');

        $this->client->submitForm('Speichern', [
            'elo_ranges[rows][5][minElo]' => '930',
            'elo_ranges[rows][5][startingElo]' => '970',
        ]);
        self::assertResponseRedirects();
        $ranges = repository(EloRange::class)->findBy(['startYear' => $season->startYear], ['classification' => 'ASC']);
        self::assertCount(22, $ranges);
        self::assertSame(970, $ranges[5]->startingElo);
    }

    #[Test]
    public function closesTheRatingsOfTheOldestOpenSeasonOfEachRegion(): void
    {
        $season = SeasonFactory::new()->forYear(2026)->current()->create();
        $next = SeasonFactory::new()->forYear(2027)->create();
        $bern = SeasonFactory::new(['region' => RegionFactory::createOne(['slug' => 'be'])])->forYear(2027)->create();

        $this->client->request('GET', '/admin/season');
        self::assertSelectorCount(1, sprintf('a[href*="/admin/season/%s/close-ratings"]', $season->id));
        self::assertSelectorNotExists(sprintf('a[href*="/admin/season/%s/close-ratings"]', $next->id));
        self::assertSelectorCount(1, sprintf('a[href*="/admin/season/%s/close-ratings"]', $bern->id), 'other region');

        $this->client->request('GET', sprintf('/admin/season/%s/close-ratings', $season->id));
        self::assertSelectorTextContains('body', 'Klassierungen für 2027/28 aus den Elo-Bereichen berechnen');
        self::assertSelectorTextContains('body', 'Elo-Werte bis Ende 2026/27 einfrieren');
        $this->client->submitForm('Speichern');
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', 'Zürich 2026/27 abgeschlossen, 0 Klassierungen berechnet.');
        self::assertNotNull(refresh($season)->ratingsClosedAt);
        self::assertSame(1, repository(RatingFreeze::class)->count([]));
    }
}
