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
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;
use function Zenstruck\Foundry\Persistence\save;

final class ContactPageTest extends WebTestCase
{
    use Factories;
    use NoMissingTranslationsTrait;
    use ResetDatabase;

    private KernelBrowser $client;
    private ContentBlock $text;

    #[\Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $existing = repository(ContentBlock::class)->findOneBy(['key' => ContentKey::Contact]);
        $this->text = $existing instanceof ContentBlock ? $existing : save(new ContentBlock(ContentKey::Contact));
    }

    #[Test]
    public function footerLinksToTheContactPageWithTheTksText(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());
        $this->client->request('GET', sprintf('/admin/content-block/%s/edit', $this->text->id->toRfc4122()));
        $this->client->submitForm('Speichern', ['content_block[body]' => "## TK\n\nFragen an tk@example.com"]);
        self::assertSame("## TK\n\nFragen an tk@example.com", refresh($this->text)->body);

        $this->client->request('GET', '/');
        $this->client->enableProfiler();
        $this->client->clickLink('Kontakt & Impressum');

        self::assertResponseIsSuccessful();
        self::assertNoMissingTranslations($this->client);
        self::assertSelectorTextSame('h1', 'Kontakt & Impressum');
        self::assertSelectorTextSame('main h2', 'TK');
        self::assertSelectorExists('main a[href="mailto:tk@example.com"]');
    }

    #[Test]
    public function emptyTextShowsAHint(): void
    {
        $this->text->rewrite(null, null, new \DateTimeImmutable());
        save($this->text);

        $this->client->request('GET', '/contact');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Die Kontaktangaben folgen.');
    }

    #[Test]
    public function adminListsTheContactText(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create());

        $this->client->request('GET', '/admin/content-block');

        self::assertSelectorTextContains('body', 'Kontakt');
    }
}
