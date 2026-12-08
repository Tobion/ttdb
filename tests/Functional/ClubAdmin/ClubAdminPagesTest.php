<?php

declare(strict_types=1);

namespace App\Tests\Functional\ClubAdmin;

use App\Story\PagesStory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Every club admin page renders with realistic data and without untranslated texts.
 */
final class ClubAdminPagesTest extends WebTestCase
{
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'overview' => [''];
        yield 'players' => ['/players'];
        yield 'carry over' => ['/players/carry-over'];
        yield 'new player' => ['/players/new'];
        yield 'register existing player' => ['/players/register'];
        yield 'teams' => ['/teams'];
        yield 'new league team' => ['/teams/new/{league}'];
        yield 'edit unassigned team' => ['/teams/{team}/edit'];
        yield 'venues' => ['/venues'];
        yield 'new venue' => ['/venues/new'];
        yield 'help' => ['/help'];
    }

    #[Test]
    #[DataProvider('pages')]
    public function clubAdminCanOpenPage(string $path): void
    {
        $client = static::createClient();
        $client->loginUser(PagesStory::clubAdmin());

        $client->enableProfiler();
        $client->request(
            'GET',
            '/club-admin/muster'
                . strtr($path, [
                    '{league}' => PagesStory::league()->id->toRfc4122(),
                    '{team}' => PagesStory::cupTeam()->id->toRfc4122(),
                ]),
        );

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($client);
    }

    #[Test]
    public function helpTabShowsTheClubAdminGuide(): void
    {
        $client = static::createClient();
        $client->loginUser(PagesStory::clubAdmin());

        $crawler = $client->request('GET', '/club-admin/muster');
        $client->click($crawler->filter('.tabs')->selectLink('Anleitung')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Anleitung für Club-Admins');
        self::assertSelectorExists('.tabs a[aria-current="page"][href="/club-admin/muster/help"]');
        self::assertSelectorTextContains('.guide h2', 'Anmelden');
        self::assertSelectorTextContains('.guide', 'Spieler aus Vorsaison übernehmen');
        // Screenshots are served as versioned assets
        self::assertSelectorExists('.guide img[src^="/assets/guide/club-overview-"][alt]');
    }

    #[Test]
    public function overviewShowsTheSeasonsKeyFigures(): void
    {
        $client = static::createClient();
        $client->loginUser(PagesStory::clubAdmin());

        $client->request('GET', '/club-admin/muster');

        self::assertSelectorTextContains('h2', 'Saison 2027/28');
        self::assertSelectorExists('main a[href="/club/muster"]');
        $cards = $client
            ->getCrawler()
            ->filter('.stat-cards > div')
            ->each(static fn($card): string => trim((string) preg_replace('/\s+/', ' ', $card->text())));
        self::assertSame(
            [
                'Spieler 1 angemeldet 1 noch nicht von der TK bestätigt',
                'Mannschaften Mannschaftsmeisterschaft: 1 Mannschaftscup: 1 1 noch keiner Kategorie zugeteilt',
                'Spiellokale 1 aktives',
            ],
            $cards,
        );
        self::assertSelectorNotExists('main a.button');
    }
}
