<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Factory\AppUserFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Security headers (M12): enforced framing/sniffing/referrer rules, the Content Security Policy as
 * report-only with the nonce of the page's inline scripts, and the endpoint receiving violation reports.
 */
final class SecurityHeadersTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function publicPagesSendTheSecurityHeaders(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/clubs');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Referrer-Policy', 'strict-origin-when-cross-origin');
        self::assertResponseNotHasHeader('X-Content-Security-Policy-Report-Only');

        $policy = (string) $client->getResponse()->headers->get('Content-Security-Policy-Report-Only');
        self::assertStringContainsString("default-src 'self'", $policy);
        self::assertStringContainsString("frame-ancestors 'none'", $policy);
        self::assertStringContainsString('report-uri /csp-report', $policy);
        self::assertStringNotContainsString("'unsafe-inline' 'nonce", $policy, 'no level 1 fallback for scripts');

        // The import map (inline script) and Turbo's meta tag carry the nonce allowed by the policy.
        $nonce = (string) $crawler->filter('meta[name="csp-nonce"]')->attr('content');
        self::assertNotSame('', $nonce);
        self::assertStringContainsString(sprintf("script-src 'self' 'nonce-%s'", $nonce), $policy);
        self::assertCount(1, $crawler->filter(sprintf('script[type="importmap"][nonce="%s"]', $nonce)));
        self::assertCount(0, $crawler->filter('[onchange], [onclick], [onsubmit]'), 'no inline event handlers');
    }

    #[Test]
    public function adminPagesUseTheNonceForEasyAdminScripts(): void
    {
        $client = static::createClient();
        $client->loginUser(AppUserFactory::new()->tk()->create());
        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        $policy = (string) $client->getResponse()->headers->get('Content-Security-Policy-Report-Only');
        $nonce = (string) $crawler->filter('script[type="importmap"]')->attr('nonce');
        self::assertNotSame('', $nonce);
        self::assertStringContainsString(sprintf("'nonce-%s'", $nonce), $policy);
        self::assertCount(1, $crawler->filter('link[rel="stylesheet"][href*="/assets/styles/admin"]'));
    }

    #[Test]
    public function violationReportsAreAccepted(): void
    {
        $client = static::createClient();
        $client->request(
            'POST',
            '/csp-report',
            server: ['CONTENT_TYPE' => 'application/csp-report'],
            content: (string) json_encode([
                'csp-report' => [
                    'document-uri' => 'http://localhost/clubs',
                    'violated-directive' => 'script-src',
                    'effective-directive' => 'script-src',
                    'blocked-uri' => 'inline',
                ],
            ]),
        );

        self::assertResponseStatusCodeSame(204);
    }
}
