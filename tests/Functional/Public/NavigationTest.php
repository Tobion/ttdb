<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Factory\SeasonFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class NavigationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function standingsLinkToTheSeasonWhileItHasNoLeague(): void
    {
        $client = static::createClient();
        SeasonFactory::new()->forYear(2027)->current()->create();

        $client->request('GET', '/');

        self::assertSelectorTextSame('nav a[href="/season/2027-28"]', 'Tabellen');
    }
}
