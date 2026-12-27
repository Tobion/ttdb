<?php

declare(strict_types=1);

namespace App\Tests\Functional\Public;

use App\Domain\Content\ContentKey;
use App\Entity\ContentBlock;
use App\Factory\AppUserFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;

/**
 * Privacy statement (SPEC §2.7): the default text until the TK saves their own, linked in the footer,
 * on the login page and at the scoresheet upload.
 */
#[ResetDatabase]
final class PrivacyPageTest extends WebTestCase
{
    use NoMissingTranslationsTrait;

    private KernelBrowser $client;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    #[Test]
    public function defaultTextIsShownAndLinkedUntilTheTkWritesTheirOwn(): void
    {
        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', '/players');
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorExists('.site-footer a[href="/contact"]');
        $this->client->click($crawler->filter('.site-footer')->selectLink('Datenschutz')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Datenschutz');
        self::assertSelectorTextContains('.prose', 'Anthropic');
        self::assertSelectorTextContains('.prose', 'Infomaniak');
        self::assertSelectorExists('.prose a[href="/contact"]');
        self::assertSelectorExists('.document__toc a[href="#cookies"]');
        self::assertSelectorExists('.prose h2#cookies');

        $this->client->request('GET', '/login');
        self::assertSelectorExists('a[href="/privacy"]');
    }

    #[Test]
    public function tkEditsTheDefaultText(): void
    {
        $block = repository(ContentBlock::class)->findOneBy(['key' => ContentKey::Privacy]);
        self::assertInstanceOf(ContentBlock::class, $block, 'created by the migration');
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->client->enableProfiler();
        $crawler = $this->client->request('GET', sprintf('/admin/content-block/%s/edit', $block->id->toRfc4122()));
        self::assertNoMissingTranslations($this->client);
        $body = $crawler->filter('textarea[name="content_block[body]"]')->text();
        self::assertStringContainsString('## Verantwortlich', $body, 'the form starts from the default text');

        $this->client->submitForm('Speichern', [
            'content_block[body]' => "## Verantwortlich\n\nTischtennisverband Beispiel, Musterstrasse 1, 8000 Zürich",
        ]);
        self::assertResponseRedirects();
        self::assertNotNull(refresh($block)->updatedAt);

        $this->client->request('GET', '/privacy');
        self::assertSelectorTextContains('.prose', 'Musterstrasse 1');
        self::assertSelectorTextNotContains('.prose', 'Anthropic');

        $this->client->request('GET', '/admin/content-block');
        self::assertSelectorTextContains('body', 'Datenschutz');
        self::assertSelectorTextContains('body', 'Kontakt & Impressum');
    }
}
