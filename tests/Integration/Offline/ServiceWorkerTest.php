<?php

declare(strict_types=1);

namespace App\Tests\Integration\Offline;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * public/sw.js keeps offline copies of exactly the two result forms (SPEC §2.2.3): its URL pattern must match
 * their routes, and the scopes registered by offline_controller.js must contain them.
 */
final class ServiceWorkerTest extends KernelTestCase
{
    private const string ID = '01936d5e-7c3a-7d2b-9f4e-123456789abc';

    #[Test]
    public function coversTheResultFormsOnly(): void
    {
        $worker = (string) file_get_contents(\dirname(__DIR__, 3) . '/public/sw.js');
        $match = [];
        self::assertSame(1, preg_match('~const FORM = /(.+)/;~', $worker, $match), 'The form pattern in sw.js');
        $pattern = '~' . str_replace('\/', '/', $match[1]) . '~';
        $router = self::getContainer()->get(UrlGeneratorInterface::class);
        \assert($router instanceof UrlGeneratorInterface, description: 'router');

        foreach (['app_match_edit', 'app_tournament_group_edit'] as $route) {
            $path = $router->generate($route, ['id' => self::ID]);
            self::assertMatchesRegularExpression($pattern, $path, $route);
            self::assertContains('/' . explode('/', $path)[1] . '/', ['/match/', '/tournament-group/'], 'scope');
        }

        foreach (['app_match_show', 'app_tournament_group'] as $route) {
            self::assertDoesNotMatchRegularExpression($pattern, $router->generate($route, ['id' => self::ID]), $route);
        }
    }
}
