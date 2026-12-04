<?php

declare(strict_types=1);

namespace App\Domain\Slug;

use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Creates URL slugs: lowercase ASCII with German transliteration ("Züri Nord" → "zueri-nord").
 */
final readonly class SlugGenerator
{
    private AsciiSlugger $slugger;

    public function __construct()
    {
        $this->slugger = new AsciiSlugger('de');
    }

    public function slugify(string $text): string
    {
        $slug = $this->slugger->slug($text)->lower()->toString();

        if ('' === $slug) {
            throw new \InvalidArgumentException(sprintf('Cannot create a slug from "%s".', $text));
        }

        return $slug;
    }

    /**
     * Returns a slug that is not taken yet by appending "-2", "-3", … if necessary.
     *
     * @param \Closure(string): bool $isTaken
     */
    public function uniqueSlug(string $text, \Closure $isTaken): string
    {
        $base = $this->slugify($text);
        $slug = $base;

        for ($suffix = 2; $isTaken($slug); ++$suffix) {
            $slug = $base . '-' . $suffix;
        }

        return $slug;
    }
}
