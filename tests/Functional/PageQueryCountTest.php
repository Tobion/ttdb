<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AppUser;
use App\Story\AppStory;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * Pages load their data in batches: with the dev data (realistic volume) no page needs a query per row
 * (team, player, game). The dev data is loaded once for all pages.
 */
#[ResetDatabase]
final class PageQueryCountTest extends WebTestCase
{
    private const int MAX_QUERIES = 15;

    /**
     * Pages with several forms and choice lists, the start page with a block per region's current season,
     * the season overview with a query per key figure.
     */
    private const array MAX_QUERIES_OF = [
        'home' => 20,
        'season' => 16,
        'match edit' => 30,
        'tournament draw' => 25,
    ];

    #[Test]
    public function pagesDoNotQueryPerRow(): void
    {
        $client = static::createClient();
        AppStory::load();
        $pages = $this->pages();
        $counts = [];

        foreach ($pages['public'] as $name => $url) {
            $counts[$name] = self::queryCount($client, $url);
        }

        $client->loginUser($this->tk());

        foreach ($pages['tk'] as $name => $url) {
            $counts[$name] = self::queryCount($client, $url);
        }

        self::assertSame(
            [],
            array_filter(
                $counts,
                static fn(int $count, string $name): bool => (
                    $count > (self::MAX_QUERIES_OF[$name] ?? self::MAX_QUERIES)
                ),
                ARRAY_FILTER_USE_BOTH,
            ),
            'queries per page',
        );
    }

    /**
     * Pages with the most rows of the dev data.
     *
     * @return array{public: array<string, string>, tk: array<string, string>}
     */
    private function pages(): array
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $one = static fn(string $sql): string => (string) $connection->fetchOne($sql);
        $season = $one('SELECT slug FROM season WHERE is_current');
        $region = $one(
            'SELECT r.slug FROM region r JOIN season s ON s.region_id = r.id WHERE s.is_current ORDER BY r.slug DESC',
        );
        $competition = static fn(string $type): string => $one(
            "SELECT c.id FROM competition c JOIN season s ON s.id = c.season_id WHERE s.is_current AND c.type = '"
            . $type
            . "' ORDER BY c.id",
        );
        $mostGames = static fn(string $type): string => $one(
            'SELECT m.id FROM team_match m JOIN game g ON g.match_id = m.id'
            . " JOIN competition c ON c.id = m.competition_id WHERE c.type = '"
            . $type
            . "' GROUP BY m.id ORDER BY count(*) DESC, m.id LIMIT 1",
        );
        $club = $one(
            'SELECT c.slug FROM club c JOIN team t ON t.club_id = c.id GROUP BY c.slug ORDER BY count(*) DESC, c.slug LIMIT 1',
        );
        $tournamentGroup = $one(
            'SELECT tg.id FROM tournament_group tg JOIN game g ON g.tournament_group_id = tg.id'
            . ' GROUP BY tg.id ORDER BY count(*) DESC, tg.id LIMIT 1',
        );
        $category = $one('SELECT category_id FROM tournament_group GROUP BY 1 ORDER BY count(*) DESC, 1 LIMIT 1');
        $round = $one(
            'SELECT r.id FROM tournament_round r JOIN tournament_group g ON g.round_id = r.id'
            . ' GROUP BY r.id ORDER BY count(*) DESC, r.id LIMIT 1',
        );

        return [
            'public' => [
                'home' => '/',
                'region' => '/region/' . $region,
                'season' => '/season/' . $season,
                'schedule' => '/season/' . $season . '/schedule',
                'search' => '/search?q=bank',
                'league' => '/league/' . $competition('league'),
                'group' =>
                    '/group/'
                        . $one(
                            'SELECT group_id FROM team_match WHERE group_id IS NOT NULL GROUP BY 1 ORDER BY count(*) DESC, 1 LIMIT 1',
                        ),
                'cup' => '/cup/' . $competition('cup'),
                'tournament' => '/tournament/' . $competition('tournament'),
                'tournament category' => '/tournament/' . $competition('tournament') . '/category/' . $category,
                'tournament group' => '/tournament-group/' . $tournamentGroup,
                'club' => '/club/' . $club,
                'club history' => '/club/' . $club . '/history',
                'ranking' => '/players',
                'elo help' => '/help/elo',
                'team' =>
                    '/team/'
                        . $one(
                            'SELECT t.id FROM team t JOIN competition c ON c.id = t.competition_id'
                            . " JOIN season s ON s.id = c.season_id WHERE s.is_current AND c.type = 'league' ORDER BY t.id LIMIT 1",
                        ),
                'league match' => '/match/' . $mostGames('league'),
                'cup match' => '/match/' . $mostGames('cup'),
                'player' =>
                    '/player/' . $one('SELECT player_id FROM game_player GROUP BY 1 ORDER BY count(*) DESC, 1 LIMIT 1'),
                'club calendar' => '/calendar/club/' . $club . '.ics',
            ],
            'tk' => [
                'match edit' => '/match/' . $mostGames('league') . '/edit',
                'tournament group edit' => '/tournament-group/' . $tournamentGroup . '/edit',
                'admin' => '/admin',
                'admin seasons' => '/admin/season',
                'admin clubs' => '/admin/club',
                'admin venues' => '/admin/venue',
                'admin persons' => '/admin/person',
                'admin accounts' => '/admin/app-user',
                'admin registrations' => '/admin/player-registration',
                'admin players' => '/admin/player',
                'admin competitions' => '/admin/competition',
                'admin categories' => '/admin/category',
                'admin groups' => '/admin/match-group',
                'admin teams' => '/admin/team',
                'admin matches' => '/admin/team-match',
                'admin blocked dates' => '/admin/blocked-date',
                'admin rounds' => '/admin/tournament-round',
                'tournament entries' => '/admin/competition/' . $competition('tournament') . '/entries',
                'tournament draw' => '/admin/tournament-round/' . $round . '/draw?category=' . $category,
            ],
        ];
    }

    private function tk(): AppUser
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $tk = $entityManager->getRepository(AppUser::class)->findOneBy(['tk' => true]);
        self::assertInstanceOf(AppUser::class, $tk);

        return $tk;
    }

    private static function queryCount(KernelBrowser $client, string $url): int
    {
        // The first request of a kernel also counts the setup's queries.
        $client->request('GET', $url);
        $client->enableProfiler();
        $client->request('GET', $url);
        self::assertResponseIsSuccessful($url);
        $profile = $client->getProfile();
        self::assertInstanceOf(Profile::class, $profile);
        $collector = $profile->getCollector('db');
        self::assertInstanceOf(DoctrineDataCollector::class, $collector);

        return $collector->getQueryCount();
    }
}
