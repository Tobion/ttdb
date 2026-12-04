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
        yield 'edit team' => ['/teams/{team}/edit'];
        yield 'venues' => ['/venues'];
        yield 'new venue' => ['/venues/new'];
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
                    '{team}' => PagesStory::team()->id->toRfc4122(),
                ]),
        );

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($client);
    }
}
