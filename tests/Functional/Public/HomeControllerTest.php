<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeControllerTest extends WebTestCase
{
    #[Test]
    public function homePageRendersInGerman(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Firmensport Tischtennis Zürich');
        self::assertSelectorExists('html[lang="de-CH"]');
    }

    #[Test]
    public function unknownPageReturnsNotFound(): void
    {
        $client = static::createClient();
        $client->request('GET', '/does-not-exist');

        self::assertResponseStatusCodeSame(404);
    }
}
