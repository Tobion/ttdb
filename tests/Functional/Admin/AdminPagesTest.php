<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\AppUserFactory;
use App\Story\PagesStory;
use App\Tests\Support\NoMissingTranslationsTrait;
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
    use NoMissingTranslationsTrait;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'dashboard' => ['/admin'];
        yield 'guide' => ['/admin/guide'];
        yield 'seasons' => ['/admin/season'];
        yield 'new season' => ['/admin/season/new'];
        yield 'blocked dates' => ['/admin/blocked-date'];
        yield 'new blocked date' => ['/admin/blocked-date/new'];
        yield 'clubs' => ['/admin/club'];
        yield 'new club' => ['/admin/club/new'];
        yield 'venues' => ['/admin/venue'];
        yield 'new venue' => ['/admin/venue/new'];
        yield 'venue filters' => ['/admin/venue/render-filters'];
        yield 'persons' => ['/admin/person'];
        yield 'new person' => ['/admin/person/new'];
        yield 'accounts' => ['/admin/app-user'];
        yield 'new account' => ['/admin/app-user/new'];
        yield 'registrations' => ['/admin/player-registration'];
        yield 'registration filters' => ['/admin/player-registration/render-filters'];
        yield 'blocked date filters' => ['/admin/blocked-date/render-filters'];
        yield 'players' => ['/admin/player'];
        yield 'competitions' => ['/admin/competition'];
        yield 'new competition' => ['/admin/competition/new'];
        yield 'categories' => ['/admin/category'];
        yield 'new category' => ['/admin/category/new'];
        yield 'groups' => ['/admin/match-group'];
        yield 'new group' => ['/admin/match-group/new'];
        yield 'teams' => ['/admin/team'];
        yield 'team filters' => ['/admin/team/render-filters'];
        yield 'team edit' => ['/admin/team/{team}/edit'];
        yield 'matches' => ['/admin/team-match'];
        yield 'new match' => ['/admin/team-match/new'];
        yield 'match filters' => ['/admin/team-match/render-filters'];
        yield 'matches with unknown players' => ['/admin/team-match?filters[unknownPlayers]=1'];
        yield 'matches awaiting the result' => ['/admin/team-match?filters[awaitingResult]=1'];
        yield 'matches with scoresheet photo' => ['/admin/team-match?filters[scoresheet]=1'];
    }

    #[Test]
    #[DataProvider('pages')]
    public function tkCanOpenPage(string $url): void
    {
        $client = static::createClient();
        $client->loginUser(PagesStory::tk());

        $client->enableProfiler();
        $client->request('GET', str_replace('{team}', PagesStory::team()->id->toRfc4122(), $url));

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($client);
    }

    #[Test]
    public function adminUsesTheSiteIcon(): void
    {
        $client = static::createClient();
        $client->loginUser(PagesStory::tk());

        $client->request('GET', '/admin');

        self::assertSelectorExists('head link[rel="shortcut icon"][href="/favicon.svg"]');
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
        $client->loginUser(PagesStory::clubAdmin());
        $client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);

        $client->loginUser(AppUserFactory::createOne());
        $client->request('GET', '/admin/club');
        self::assertResponseStatusCodeSame(403);
    }
}
