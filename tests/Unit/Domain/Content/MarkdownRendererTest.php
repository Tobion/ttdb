<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Content;

use App\Domain\Content\MarkdownRenderer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MarkdownRendererTest extends TestCase
{
    #[Test]
    public function rendersMarkdown(): void
    {
        $html = new MarkdownRenderer()->toHtml("## Titel\n\n**fett** und *kursiv*\n\n- eins\n- zwei");

        self::assertStringContainsString('<h2>Titel</h2>', $html);
        self::assertStringContainsString('<strong>fett</strong>', $html);
        self::assertStringContainsString('<em>kursiv</em>', $html);
        self::assertStringContainsString('<li>zwei</li>', $html);
    }

    #[Test]
    public function escapesRawHtml(): void
    {
        $html = new MarkdownRenderer()->toHtml("<script>alert(1)</script>\n\nText <img src=x onerror=alert(1)>");

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    #[Test]
    public function dropsUnsafeLinks(): void
    {
        $html = new MarkdownRenderer()->toHtml(
            '[Klick](javascript:alert(1)) [Bild](data:text/html;base64,PHNjcmlwdD4=)',
        );

        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('data:', $html);
    }

    #[Test]
    public function marksExternalLinksAndLinksBareUrls(): void
    {
        $html = new MarkdownRenderer()->toHtml(
            '[Reglement](https://example.com/wr.pdf), siehe auch https://example.org',
        );

        self::assertStringContainsString(
            '<a rel="noopener noreferrer" href="https://example.com/wr.pdf">Reglement</a>',
            $html,
        );
        self::assertStringContainsString('href="https://example.org"', $html);
    }
}
