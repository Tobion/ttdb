<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\AppUserFactory;
use App\Story\AppStory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Every admin page renders with realistic data, and only the TK has access.
 */
final class AdminPagesTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'dashboard' => ['/admin'];
        yield 'seasons' => ['/admin/season'];
        yield 'new season' => ['/admin/season/new'];
        yield 'blocked dates' => ['/admin/blocked-date'];
        yield 'new blocked date' => ['/admin/blocked-date/new'];
        yield 'clubs' => ['/admin/club'];
        yield 'new club' => ['/admin/club/new'];
        yield 'persons' => ['/admin/person'];
        yield 'new person' => ['/admin/person/new'];
        yield 'accounts' => ['/admin/app-user'];
        yield 'new account' => ['/admin/app-user/new'];
        yield 'registrations' => ['/admin/player-registration'];
        yield 'registration filters' => ['/admin/player-registration/render-filters'];
        yield 'blocked date filters' => ['/admin/blocked-date/render-filters'];
        yield 'players' => ['/admin/player'];
    }

    #[Test]
    #[DataProvider('pages')]
    public function tkCanOpenPage(string $url): void
    {
        $client = static::createClient();
        AppStory::load();
        $client->loginUser(AppUserFactory::repository()->findOneBy(['email' => 'tk@example.com']) ?? self::fail());

        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function anonymousUsersAreSentToLogin(): void
    {
        $client = static::createClient();

        $client->request('GET', '/admin');

        self::assertResponseRedirects('/login');
    }

    #[Test]
    public function clubAdminsAndOtherUsersAreDenied(): void
    {
        $client = static::createClient();
        AppStory::load();

        foreach (['tk-chef-1@example.com'] as $email) {
            $client->loginUser(AppUserFactory::repository()->findOneBy(['email' => $email]) ?? self::fail());
            $client->request('GET', '/admin');
            self::assertResponseStatusCodeSame(403);
        }

        $client->loginUser(AppUserFactory::createOne());
        $client->request('GET', '/admin/club');
        self::assertResponseStatusCodeSame(403);
    }
}
