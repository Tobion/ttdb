<?php

declare(strict_types=1);

namespace App\Domain\Content;

/**
 * Markdown rendered to HTML, with the entries of its table of contents (the `##` headings).
 */
final readonly class RenderedMarkdown
{
    /**
     * @param list<TableOfContentsEntry> $headings
     */
    public function __construct(
        public string $html,
        public array $headings,
    ) {}
}
