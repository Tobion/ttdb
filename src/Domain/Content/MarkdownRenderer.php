<?php

declare(strict_types=1);

namespace App\Domain\Content;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkProcessor;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\StringContainerHelper;

/**
 * Markdown of the TK's texts to HTML (SPEC §2.7): raw HTML is escaped, unsafe links (`javascript:`,
 * `data:` …) are dropped, external links get `rel="noopener noreferrer"`; bare URLs become links; GitHub-style
 * tables. Headings get an id from their text (`## Häufige Fragen` → `id="haeufige-fragen"`) to link to and for a table of contents.
 */
final readonly class MarkdownRenderer
{
    private MarkdownConverter $converter;

    public function __construct()
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'external_link' => [
                'internal_hosts' => [],
                'open_in_new_window' => false,
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
            'slug_normalizer' => ['instance' => new HeadingSlugNormalizer()],
            'heading_permalink' => [
                'insert' => HeadingPermalinkProcessor::INSERT_NONE,
                'apply_id_to_heading' => true,
                'id_prefix' => '',
                'fragment_prefix' => '',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new AutolinkExtension());
        $environment->addExtension(new StrikethroughExtension());
        $environment->addExtension(new TableExtension());
        $environment->addExtension(new ExternalLinkExtension());
        $environment->addExtension(new HeadingPermalinkExtension());
        $this->converter = new MarkdownConverter($environment);
    }

    public function toHtml(string $markdown): string
    {
        return $this->converter->convert($markdown)->getContent();
    }

    /**
     * The HTML and its second-level headings (`##`) for a table of contents.
     */
    public function render(string $markdown): RenderedMarkdown
    {
        $result = $this->converter->convert($markdown);
        $headings = [];
        foreach ($result->getDocument()->iterator() as $node) {
            if (!$node instanceof Heading || 2 !== $node->getLevel()) {
                continue;
            }

            $id = (string) $node->data->get('attributes/id', ''); // set by HeadingPermalinkExtension
            if ('' !== $id) {
                $headings[] = new TableOfContentsEntry($id, StringContainerHelper::getChildText($node));
            }
        }

        return new RenderedMarkdown($result->getContent(), $headings);
    }
}
