<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Query\SearchQuery;
use App\Twig\SearchFunctions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SearchFunctionsTest extends TestCase
{
    #[Test]
    public function marksWordsStartingWithAQueryWord(): void
    {
        self::assertSame('<mark>Erika</mark> <mark>Müller</mark>-Meier', SearchFunctions::highlight('Erika Müller-Meier', [
            'muller',
            'er',
        ]));
    }

    #[Test]
    public function escapesTheText(): void
    {
        self::assertSame('&lt;b&gt;Bank&lt;/b&gt; <mark>AG</mark>', SearchFunctions::highlight('<b>Bank</b> AG', [
            'ag',
        ]));
    }

    #[Test]
    public function splitsTheQueryIntoWords(): void
    {
        self::assertSame(['erika', 'Müller', 'Meier'], SearchQuery::words('  erika Müller-Meier '));
        self::assertSame([], SearchQuery::words(' e '));
        self::assertCount(5, SearchQuery::words('a b c d e f g'));
    }
}
