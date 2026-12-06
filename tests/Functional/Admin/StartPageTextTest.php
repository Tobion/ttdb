<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Domain\Content\ContentKey;
use App\Entity\ContentBlock;
use App\Factory\AppUserFactory;
use App\Factory\PersonFactory;
use App\Tests\Support\NoMissingTranslationsTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\refresh;
use function Zenstruck\Foundry\Persistence\repository;
use function Zenstruck\Foundry\Persistence\save;

final class StartPageTextTest extends WebTestCase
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
        $existing = repository(ContentBlock::class)->findOneBy(['key' => ContentKey::Home]);
        $this->text = $existing instanceof ContentBlock ? $existing : save(new ContentBlock(ContentKey::Home));
    }

    #[Test]
    public function tkEditsTheTextShownOnTheStartPage(): void
    {
        $this->client->loginUser(AppUserFactory::new()->tk()->create([
            'person' => PersonFactory::new(['firstName' => 'Theo', 'lastName' => 'Kommission']),
        ]));

        $this->client->request('GET', '/admin/content-block');
        $edit = sprintf('/admin/content-block/%s/edit', $this->text->id->toRfc4122());
        self::assertSelectorExists(sprintf('a.action-edit[href$="%s"]', $edit));
        $this->client->enableProfiler();
        $this->client->request('GET', $edit);
        self::assertNoMissingTranslations($this->client);
        $this->client->submitForm('Speichern', [
            'content_block[body]' => "## Saisonstart\n\nSiehe [Reglement](https://example.com/wr.pdf) <b>jetzt</b>",
        ]);
        self::assertResponseRedirects();

        $text = refresh($this->text);
        self::assertSame('Theo Kommission', $text->updatedBy?->person->fullName);
        self::assertNotNull($text->updatedAt);

        $this->client->request('GET', '/admin/content-block');
        self::assertSelectorTextContains('body', 'Startseite');
        self::assertSelectorTextContains('body', 'Theo Kommission');

        $this->client->request('GET', '/');
        self::assertSelectorTextSame('.content-text h2', 'Saisonstart');
        self::assertSelectorExists('.content-text a[href="https://example.com/wr.pdf"][rel~="noopener"]');
        self::assertSelectorNotExists('.content-text b');
        self::assertSelectorTextContains('.content-text', '<b>jetzt</b>');
    }

    #[Test]
    public function emptyTextShowsNothing(): void
    {
        $this->text->rewrite('  ', null, new \DateTimeImmutable());
        save($this->text);

        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertNull(refresh($this->text)->body);
        self::assertSelectorNotExists('.content-text');
    }

    #[Test]
    public function onlyTheTkEditsTexts(): void
    {
        $this->client->loginUser(AppUserFactory::createOne());

        $this->client->request('GET', '/admin/content-block');

        self::assertResponseStatusCodeSame(403);
    }
}
