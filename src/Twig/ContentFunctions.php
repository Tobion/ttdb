<?php

declare(strict_types=1);

namespace App\Twig;

use App\Domain\Content\MarkdownRenderer;
use Twig\Attribute\AsTwigFilter;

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
}
