<?php

declare(strict_types=1);

namespace App\Twig;

use App\Domain\Content\MarkdownRenderer;
use App\Domain\Content\RenderedMarkdown;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Markdown of the TK's editable texts (SPEC §2.7) as safe HTML.
 */
final readonly class ContentFunctions
{
    public function __construct(
        private MarkdownRenderer $markdown,
    ) {}

    #[AsTwigFilter('markdown', isSafe: ['html'])]
    public function toHtml(?string $markdown): string
    {
        return null === $markdown ? '' : $this->markdown->toHtml($markdown);
    }

    /**
     * HTML and table of contents of a long text (help, privacy): `{% set doc = markdown_document(text) %}`.
     */
    #[AsTwigFunction('markdown_document')]
    public function document(string $markdown): RenderedMarkdown
    {
        return $this->markdown->render($markdown);
    }
}
