<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Factory\AppUserFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The TK guide (docs/tk-anleitung.md) is shown in the administration, linked in the menu.
 */
final class GuideTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function tkReadsTheGuideInTheAdministration(): void
    {
        $client = static::createClient();
        $client->loginUser(AppUserFactory::new()->tk()->create());

        $crawler = $client->request('GET', '/admin');
        $client->click($crawler->selectLink('Anleitung')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Anleitung für die Technische Kommission');
        self::assertSelectorExists('#main h2');
        self::assertSelectorExists('#main table th', 'the timeline is a Markdown table');
        self::assertSelectorTextContains('#main', 'Als aktuelle Saison setzen');
        self::assertSelectorExists('#main img[src^="/assets/guide/admin-dashboard-"][alt]');
    }

    #[Test]
    public function clubAdminsCannotOpenIt(): void
    {
        $client = static::createClient();
        $client->loginUser(AppUserFactory::createOne());

        $client->request('GET', '/admin/guide');

        self::assertResponseStatusCodeSame(403);
    }
}
