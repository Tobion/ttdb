<?php

declare(strict_types=1);

namespace App\Domain\Content;

use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads a guide from `docs/`: the file in the repository is the single source; its first heading
 * becomes the page title, the rest is rendered as Markdown. Screenshots are referenced relative to the
 * file (`../assets/guide/….png`, so they also show on GitHub) and served as versioned assets in the app.
 */
final readonly class GuideReader
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/docs')]
        private string $directory,
        private AssetMapperInterface $assets,
    ) {}

    /**
     * @return array{title: ?string, markdown: string}
     */
    public function read(Guide $guide): array
    {
        $markdown = (string) file_get_contents($this->directory . '/' . $guide->value);
        $heading = [];
        $title = 1 === preg_match('/\A# (.+)\R/u', $markdown, $heading) ? $heading[1] : null;
        $markdown = (string) preg_replace('/\A# .+\R/u', replacement: '', subject: $markdown);

        return [
            'title' => $title,
            'markdown' => (string) preg_replace_callback(
                '/\]\(\.\.\/assets\/([^)\s]+)\)/',
                fn(array $match): string => (
                    '](' . ($this->assets->getPublicPath($match[1]) ?? '../assets/' . $match[1]) . ')'
                ),
                $markdown,
            ),
        ];
    }
}
