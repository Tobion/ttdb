<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Competition\CompetitionType;
use App\Entity\AppUser;
use App\Entity\Competition;
use App\Story\AppStory;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The admin lists load their rows' associations in batches: with the dev data (realistic volume) no list
 * needs a query per row.
 */
final class AdminQueryCountTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const int MAX_QUERIES = 15;

    #[Test]
    public function listsDoNotQueryPerRow(): void
    {
        $client = static::createClient();
        AppStory::load();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $tk = $entityManager->getRepository(AppUser::class)->findOneBy(['tk' => true]);
        self::assertInstanceOf(AppUser::class, $tk);
        $tournament = $entityManager
            ->getRepository(Competition::class)
            ->findOneBy(['type' => CompetitionType::Tournament]);
        self::assertInstanceOf(Competition::class, $tournament);
        $client->loginUser($tk);

        $counts = [];

        foreach ([
            '/admin',
            '/admin/season',
            '/admin/club',
            '/admin/venue',
            '/admin/person',
            '/admin/app-user',
            '/admin/player-registration',
            '/admin/player',
            '/admin/competition',
            '/admin/category',
            '/admin/match-group',
            '/admin/team',
            '/admin/team-match',
            '/admin/blocked-date',
            '/admin/tournament-round',
            '/admin/competition/' . $tournament->id->toRfc4122() . '/entries',
        ] as $url) {
            // The first request of a kernel also counts the setup's queries.
            $client->request('GET', $url);
            $client->enableProfiler();
            $client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            $profile = $client->getProfile();
            self::assertInstanceOf(Profile::class, $profile);
            $collector = $profile->getCollector('db');
            self::assertInstanceOf(DoctrineDataCollector::class, $collector);
            $counts[$url] = $collector->getQueryCount();
        }

        self::assertSame(
            [],
            array_filter($counts, static fn(int $count): bool => $count >= self::MAX_QUERIES),
            'queries per page',
        );
    }
}
