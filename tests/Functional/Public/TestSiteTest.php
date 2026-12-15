<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Factory\AppUserFactory;
use Override;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The public test instance (TEST_SITE=1, compose.test.yaml) can't be mistaken for the real site: a banner on
 * every public page and "(Test)" in the admin's title.
 */
#[ResetDatabase]
final class TestSiteTest extends WebTestCase
{
    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();
        self::setTestSite('0');
    }

    #[Test]
    public function theTestInstanceShowsABannerAndMarksTheAdmin(): void
    {
        self::setTestSite('1');
        $client = static::createClient();

        $client->request('GET', '/');
        self::assertSelectorTextContains('.test-site-banner[role="note"]', 'Testumgebung');
        self::assertSelectorTextContains('.test-site-banner', 'am 1. jedes Monats automatisch');

        $client->loginUser(AppUserFactory::new()->tk()->create());
        $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a.logo[title="Firmensport TT (Test)"]');
    }

    #[Test]
    public function theRealSiteHasNoBanner(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');
        self::assertSelectorNotExists('.test-site-banner');

        $client->loginUser(AppUserFactory::new()->tk()->create());
        $client->request('GET', '/admin');
        self::assertSelectorExists('a.logo[title="Firmensport TT"]');
    }

    /** Like the environment variable of the container (read when the kernel boots). */
    private static function setTestSite(string $value): void
    {
        $_ENV['TEST_SITE'] = $value;
        $_SERVER['TEST_SITE'] = $value;
    }
}
