<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Domain\Cup\CupAdvancement;
use App\Domain\Cup\CupDraw;
use App\Domain\Match\Forfeit;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Repository\TeamMatchRepository;
use App\Tests\Support\CupFixture;
use App\Tests\Support\NoMissingTranslationsTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;

#[ResetDatabase]
final class CupPagesTest extends WebTestCase
{
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;
    private CupFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Team1 … Team6: seeds 3, 1, 6, 2, 4, 5
        $this->fixture = new CupFixture([12, 20, 4, 15, 10, 8]);
        $draw = self::service(CupDraw::class);
        $draw->seedByPoints($this->fixture->category);
        $this->entityManager()->flush();
        $draw->build($this->fixture->category);
    }

    #[Test]
    public function draftBracketIsOnlyVisibleToTheTk(): void
    {
        $this->client->enableProfiler();
        $this->client->request('GET', $this->cupUrl());

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('main', 'Die Auslosung ist noch nicht erfolgt.');
        self::assertSelectorNotExists('.bracket');
        // The registered teams by name with their anchors; the draft seeds stay hidden.
        self::assertSelectorCount(6, '.cup-category tr[id^="team-"]');
        self::assertSelectorTextContains('.cup-category tbody tr:first-child', 'Team1 1');
        self::assertSelectorTextNotContains('.cup-category thead', 'Setzung');

        $match = $this->match(1, 1);
        $this->client->request('GET', '/match/' . $match->id->toRfc4122());
        self::assertResponseStatusCodeSame(404);

        $this->client->loginUser(AppUserFactory::createOne());
        $this->client->request('GET', '/match/' . $match->id->toRfc4122() . '/edit');
        self::assertResponseStatusCodeSame(404, 'No report entry before the bracket is published');

        $this->client->request('GET', '/season/zh-2027-28');
        self::assertSelectorTextContains('main', 'Der Cup wird hier angezeigt, sobald die Auslosung erfolgt ist.');

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', '/match/' . $match->id->toRfc4122());
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function publishedBracketShowsRoundsByesAndSeeding(): void
    {
        $this->fixture->cup->changeNotes('1. Runde bis 31. Oktober spielen.');
        self::service(CupDraw::class)->publish($this->fixture->category);
        $this->fixture->teams[1]->club->changeLogo('team2.png');
        $this->entityManager()->flush();

        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', $this->cupUrl());

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextContains('.notes', '1. Runde bis 31. Oktober spielen.');
        self::assertSelectorTextSame('.bracket-round:nth-child(1) h3', 'Viertelfinal');
        self::assertSelectorTextSame('.bracket-round:nth-child(2) h3', 'Halbfinal');
        self::assertSelectorTextSame('.bracket-round:nth-child(3) h3', 'Final');
        self::assertSelectorCount(2, '.bracket-bye');
        self::assertSelectorTextContains('.bracket-round:nth-child(1) .bracket-slot:nth-child(1)', 'Team2 1');
        self::assertSelectorTextSame(
            '.bracket-round:nth-child(1) .bracket-slot:nth-child(1) .bracket-seed',
            'Setzung 1',
        );
        self::assertSelectorTextContains('.bracket-round:nth-child(1) .bracket-slot:nth-child(1)', 'Freilos');
        self::assertSelectorTextContains('.bracket-round:nth-child(2) .bracket-slot:nth-child(1)', 'Team2 1');
        self::assertSelectorNotExists('.bracket-round:nth-child(2) .bracket-seed', 'seeds in the first round only');
        self::assertSelectorExists('.bracket-round:nth-child(1) .bracket-match:not(.bracket-bye) .bracket-seed');
        // An eye per first-round team (6 teams) highlights the team in every round.
        self::assertSelectorCount(6, '.bracket[data-controller="cup-bracket"] .highlight-toggle');
        self::assertSelectorNotExists('.bracket-round:nth-child(2) .highlight-toggle');
        // The club page links to a team's first-round line (#team-…), which pins its highlight.
        self::assertSelectorCount(6, '.bracket-round:nth-child(1) .bracket-team[id^="team-"]');
        self::assertSelectorExists(
            '.bracket-round:nth-child(2) [data-cup-bracket-target="team"][data-action="click->cup-bracket#toggle"]',
            'a click on a team in a later round pins the highlight too',
        );
        self::assertSelectorExists(sprintf('.bracket a[href="/match/%s"]', $this->match(1, 1)->id->toRfc4122()));
        self::assertSelectorTextSame(
            sprintf('.bracket a[href="/match/%s"]', $this->match(1, 1)->id->toRfc4122()),
            'Datum offen',
        );
        // A team not decided yet: where it comes from instead of "offen" – the two teams of the earlier match
        // (Team2 1 is already in: bye), else its round; no date line while a team is not known.
        $quarterFinal = $this->match(1, 1);
        self::assertSelectorTextSame('.bracket-round:nth-child(2) .bracket-slot:nth-child(1) .bracket-origin', sprintf(
            'Sieger Viertelfinal: %s / %s',
            $quarterFinal->homeTeam?->name,
            $quarterFinal->awayTeam?->name,
        ));
        self::assertSelectorExists(
            '.bracket-round:nth-child(2) .bracket-slot:nth-child(1) .bracket-origin[title="Sieger Viertelfinal"]',
        );
        self::assertSelectorNotExists('.bracket-round:nth-child(2) .bracket-slot:nth-child(1) .bracket-details');
        self::assertSelectorCount(2, '.bracket-round:nth-child(3) .bracket-origin');
        self::assertSelectorTextSame('.bracket-round:nth-child(3) .bracket-origin', 'Sieger Halbfinal');
        self::assertSelectorNotExists('.bracket-round:nth-child(3) .bracket-details');
        self::assertSelectorNotExists('.bracket-team span.hint:not(.bracket-origin)', 'no plain «offen»');
        self::assertSelectorTextContains('.seeding tbody tr:first-child', 'Team2 1');
        self::assertSelectorTextContains('.seeding tbody tr:first-child', '20');
        // The club's logo in front of the team name; none for clubs without one.
        self::assertStringEndsWith(
            '/team2.png',
            (string) $crawler->filter('.seeding tbody tr:first-child img.club-logo')->attr('src'),
        );
        self::assertSelectorCount(1, '.seeding img.club-logo');
        // Abbreviated headings (full text on hover): the list fits on phones.
        self::assertSelectorExists('.seeding thead abbr[title="Setzung"]');
        self::assertSelectorTextSame('.seeding thead abbr[title="Klassierungssumme"] [aria-hidden]', 'Kl.-Summe');
        // The players link to their page of the cup's season (not the current one).
        $player = $this->fixture->teams[2]->players()[0];
        self::assertSelectorExists(sprintf(
            '.seeding a[href="/player/%s?season=zh-2027-28"]',
            $player->id->toRfc4122(),
        ));

        $this->client->request('GET', '/season/zh-2027-28');
        self::assertSelectorExists(sprintf('main a[href="%s"]', $this->cupUrl()));

        $this->client->request('GET', '/match/' . $this->match(1, 1)->id->toRfc4122());
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function theMatchPageNamesTheCategoryTheRoundAndWhereOpenTeamsComeFrom(): void
    {
        self::service(CupDraw::class)->publish($this->fixture->category);
        $this->entityManager()->flush();

        // Quarter-final 1 is a bye of Team2: only the winner of quarter-final 2 is open in the semi-final.
        $this->client->enableProfiler();
        $this->client->request('GET', '/match/' . $this->match(2, 0)->id->toRfc4122());
        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextSame('nav.breadcrumb', 'Saison 2027/28 › Mannschaftscup › Kategorie A › Halbfinal');
        self::assertSelectorExists(sprintf(
            'nav.breadcrumb a[href="%s#%s"]',
            $this->cupUrl(),
            $this->fixture->category->id,
        ));
        self::assertSelectorTextContains('h1', 'Team2 1');
        self::assertSelectorTextContains('h1', 'Sieger Viertelfinal 2');

        $this->client->request('GET', '/match/' . $this->match(3, 0)->id->toRfc4122());
        self::assertSelectorTextContains('nav.breadcrumb', 'Kategorie A › Final');
        self::assertSelectorTextSame('h1', 'Sieger Halbfinal 1 –:– gegen Sieger Halbfinal 2');
        self::assertSelectorTextContains('title', 'Sieger Halbfinal 1 – Sieger Halbfinal 2');
    }

    #[Test]
    public function theAdminListNamesCupMatches(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $crawler = $this->client->request('GET', '/admin/team-match');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('thead', 'Gruppe / Runde');
        $final = $crawler->filter(sprintf('tr[data-id="%s"]', $this->match(3, 0)->id))->text();
        self::assertStringContainsString('Cup Kategorie A – Final', $final);
        self::assertStringContainsString('Sieger Halbfinal 1', $final);
        self::assertStringContainsString('Sieger Halbfinal 2', $final);
        $first = $this->match(1, 1);
        $row = $crawler->filter(sprintf('tr[data-id="%s"]', $first->id))->text();
        self::assertStringContainsString('Cup Kategorie A – Viertelfinal', $row);
        self::assertStringContainsString((string) $first->homeTeam?->name, $row);
    }

    #[Test]
    public function tkIsWarnedWhenACorrectionCannotMoveTheWinnerOn(): void
    {
        self::service(CupDraw::class)->publish($this->fixture->category);
        $match = $this->match(1, 2);
        $match->forfeit(Forfeit::Home);
        self::service(CupAdvancement::class)->afterResultChange($match);
        $this->match(2, 1)->forfeit(Forfeit::Away);
        $this->entityManager()->flush();

        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', '/match/' . $match->id->toRfc4122() . '/manage');
        $this->client->submitForm('TK-Änderungen speichern', ['match_admin[status]' => 'forfeit_away']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', 'Das Tableau wurde nicht angepasst.');
        $next = $this->match(2, 1);
        self::assertSame('Team1 1', refresh($next)->homeTeam?->name);
    }

    #[Test]
    public function matchListsLinkTheCupCategoryAndTheCupTeams(): void
    {
        self::service(CupDraw::class)->publish($this->fixture->category);
        $match = $this->match(1, 1);
        $this->entityManager()->flush();

        $this->client->request('GET', '/season/zh-2027-28/schedule');

        self::assertResponseIsSuccessful();
        $row = sprintf('table.match-list tr:has(a[href="/match/%s"])', $match->id->toRfc4122());
        self::assertSelectorTextContains($row, 'Cup Kategorie A, 1. Runde');
        self::assertSelectorExists(sprintf('%s a[href="%s#%s"]', $row, $this->cupUrl(), $this->fixture->category->id));
        self::assertSelectorExists(sprintf('%s a[href="%s#team-%s"]', $row, $this->cupUrl(), $match->homeTeam?->id));
        self::assertSelectorExists(sprintf('%s a[href="%s#team-%s"]', $row, $this->cupUrl(), $match->awayTeam?->id));
    }

    #[Test]
    public function aForfeitLinksAsWalkover(): void
    {
        self::service(CupDraw::class)->publish($this->fixture->category);
        $forfeited = $this->match(1, 2);
        $forfeited->forfeit(Forfeit::Home);
        $this->entityManager()->flush();

        $this->client->enableProfiler();
        $this->client->request('GET', $this->cupUrl());

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        $link = sprintf('.bracket a[href="/match/%s"]', $forfeited->id->toRfc4122());
        self::assertSelectorTextSame($link, 'w.o.');
        self::assertSelectorExists($link . ' abbr[title="Forfait (walkover)"]');
    }

    #[Test]
    public function aMatchForThirdPlaceIsShownBelowTheFinal(): void
    {
        self::service(CupDraw::class)->publish($this->fixture->category);
        // Slot 1 of the final round (imported from the old app; the draw builds only the final).
        $thirdPlace = new TeamMatch($this->fixture->cup, null, null);
        $thirdPlace->placeInBracket($this->fixture->category, 3, 1);
        $this->entityManager()->persist($thirdPlace);
        $this->entityManager()->flush();

        $this->client->enableProfiler();
        $this->client->request('GET', $this->cupUrl());

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorCount(1, '.bracket-round:nth-child(3) .bracket-slot', 'the final only');
        self::assertSelectorTextSame('.bracket > .bracket-third-place h3', 'Spiel um Platz 3');
        self::assertSelectorCount(2, '.bracket-third-place .bracket-origin');
        self::assertSelectorTextSame('.bracket-third-place .bracket-origin', 'Verlierer Halbfinal');

        // Once the semi-finals are played and their losers placed, the link to the match appears.
        $semiFinal = $this->match(2, 0);
        $thirdPlace->pairCupTeams($semiFinal->homeTeam, $this->match(2, 1)->homeTeam);
        $this->entityManager()->flush();
        $this->client->request('GET', $this->cupUrl());

        self::assertSelectorNotExists('.bracket-third-place .bracket-origin');
        self::assertSelectorExists(sprintf('.bracket-third-place a[href="/match/%s"]', $thirdPlace->id->toRfc4122()));
    }

    private function match(int $round, int $slot): TeamMatch
    {
        $match = self::service(TeamMatchRepository::class)
            ->findOneBy([
                'category' => $this->fixture->category,
                'cupRound' => $round,
                'bracketSlot' => $slot,
            ]);
        self::assertInstanceOf(TeamMatch::class, $match);

        return $match;
    }

    private function cupUrl(): string
    {
        return '/cup/' . $this->fixture->cup->id->toRfc4122();
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::service(EntityManagerInterface::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
