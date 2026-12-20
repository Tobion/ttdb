<?php

declare(strict_types=1);

namespace App\Domain\Content;

/**
 * A heading of a Markdown text: its id (the link target `#id`) and text.
 */
final readonly class TableOfContentsEntry
{
    public function __construct(
        public string $id,
        public string $title,
    ) {}
}
