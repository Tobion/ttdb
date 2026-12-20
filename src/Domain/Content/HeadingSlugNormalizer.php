<?php

declare(strict_types=1);

namespace App\Domain\Content;

use League\CommonMark\Normalizer\TextNormalizerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Heading ids in ASCII (`## Häufige Fragen` → `haeufige-fragen`): Turbo does not decode the fragment of a clicked
 * link (`#h%C3%A4ufige-fragen`) and would not find a non-ASCII id; shared links also stay readable.
 */
final readonly class HeadingSlugNormalizer implements TextNormalizerInterface
{
    private AsciiSlugger $slugger;

    public function __construct()
    {
        $this->slugger = new AsciiSlugger('de');
    }

    /**
     * @param array<string, mixed> $context
     */
    #[\Override]
    public function normalize(string $text, array $context = []): string
    {
        return $this->slugger->slug($text)->lower()->toString();
    }
}
