<?php

declare(strict_types=1);

namespace App\Domain\Content;

use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Reads a guide from `docs/`: the file in the repository is the single source; its first heading
 * becomes the page title, the rest is rendered as Markdown. The links are written so they also work on GitHub
 * and are adapted for the app:
 *
 * - screenshots relative to the file (`../assets/guide/….png`) are served as versioned assets;
 * - links to another guide (`resultate-anleitung.md`) go to its help page (`/help/results`);
 * - links to pages of the production site (`https://matchblatt.online/help/elo`) stay on this instance (`/help/elo`).
 */
final readonly class GuideReader
{
    private const string SITE = 'https://matchblatt.online';

    public function __construct(
        #[Autowire('%kernel.project_dir%/docs')]
        private string $directory,
        private AssetMapperInterface $assets,
        private UrlGeneratorInterface $urls,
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
                '/\]\(([^)\s]+)\)/',
                fn(array $match): string => '](' . $this->link($match[1]) . ')',
                $markdown,
            ),
        ];
    }

    private function link(string $target): string
    {
        if (str_starts_with($target, '../assets/')) {
            return $this->assets->getPublicPath(substr($target, \strlen('../assets/'))) ?? $target;
        }

        if (str_starts_with($target, self::SITE . '/')) {
            return substr($target, \strlen(self::SITE));
        }

        [$file, $fragment] = explode('#', $target, limit: 2) + [1 => null];
        $guide = Guide::tryFrom($file);

        if (null === $guide) {
            return $target;
        }

        $slug = $guide->slug();
        $url = null === $slug
            ? $this->urls->generate('app_help')
            : $this->urls->generate('app_help_guide', ['guide' => $slug]);

        return null === $fragment ? $url : $url . '#' . $fragment;
    }
}
