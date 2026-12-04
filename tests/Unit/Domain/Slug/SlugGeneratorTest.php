<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Slug;

use App\Domain\Slug\SlugGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SlugGeneratorTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function names(): iterable
    {
        yield 'spaces' => ['Swiss Life', 'swiss-life'];
        yield 'umlauts are transliterated' => ['Züri Nord', 'zueri-nord'];
        yield 'sharp s and more umlauts' => ['Grösse Strasse Ärger Öl', 'groesse-strasse-aerger-oel'];
        yield 'punctuation' => ['TTC Zürcher Kantonalbank (ZKB) 2', 'ttc-zuercher-kantonalbank-zkb-2'];
        yield 'accents' => ['Montréal Café', 'montreal-cafe'];
    }

    #[Test]
    #[DataProvider('names')]
    public function slugifiesNames(string $name, string $expected): void
    {
        self::assertSame($expected, new SlugGenerator()->slugify($name));
    }

    #[Test]
    public function rejectsTextWithoutSluggableCharacters(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SlugGenerator()->slugify(' – ');
    }

    #[Test]
    public function appendsSuffixUntilSlugIsFree(): void
    {
        $taken = ['swiss-life', 'swiss-life-2'];

        $slug = new SlugGenerator()->uniqueSlug('Swiss Life', static fn(string $slug): bool => in_array(
            $slug,
            $taken,
            strict: true,
        ));

        self::assertSame('swiss-life-3', $slug);
    }

    #[Test]
    public function keepsSlugWithoutSuffixWhenFree(): void
    {
        self::assertSame('ubs', new SlugGenerator()->uniqueSlug('UBS', static fn(): bool => false));
    }
}
