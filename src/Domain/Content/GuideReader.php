<?php

declare(strict_types=1);

namespace App\Domain\Content;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads a guide from `docs/`: the file in the repository is the single source; its first heading
 * becomes the page title, the rest is rendered as Markdown.
 */
final readonly class GuideReader
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/docs')]
        private string $directory,
    ) {}

    /**
     * @return array{title: ?string, markdown: string}
     */
    public function read(Guide $guide): array
    {
        $markdown = (string) file_get_contents($this->directory . '/' . $guide->value);
        $heading = [];

        return [
            'title' => 1 === preg_match('/\A# (.+)\R/u', $markdown, $heading) ? $heading[1] : null,
            'markdown' => (string) preg_replace('/\A# .+\R/u', replacement: '', subject: $markdown),
        ];
    }
}
